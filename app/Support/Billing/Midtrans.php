<?php

namespace App\Support\Billing;

use App\Models\PaymentOrder;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** Panggilan ke Midtrans. Semua kegagalan menjadi BillingError; sebab aslinya ada di log. */
class Midtrans
{
    public const LIVE = 'live';

    public const SANDBOX = 'sandbox';

    /** DANA tidak dipakai karena statusnya tidak bisa ditanyakan dengan order_id. */
    private const METHODS = [
        'other_qris', 'gopay', 'shopeepay', 'credit_card',
        'bca_va', 'bni_va', 'bri_va', 'echannel', 'permata_va', 'cimb_va', 'danamon_va', 'bsi_va', 'other_va',
        'alfamart', 'indomaret',
    ];

    public function __construct(private readonly string $serverKey, private readonly bool $live) {}

    /** null berarti pembayaran online tidak ditawarkan. */
    public static function make(): ?self
    {
        $key = (string) config('crm.midtrans.server_key');
        $live = (bool) config('crm.midtrans.production');

        return match (true) {
            $key === '' => DemoMidtrans::isAvailable() ? new DemoMidtrans : null,
            // Uang percobaan tidak boleh memperpanjang langganan di server sungguhan.
            app()->isProduction() && ! $live => null,
            default => new self($key, $live),
        };
    }

    public function mode(): string
    {
        return $this->live ? self::LIVE : self::SANDBOX;
    }

    /** @return string alamat halaman pembayaran */
    public function create(PaymentOrder $order, User $payer, string $returnUrl): string
    {
        $request = $this->http();

        // Alamat notifikasi ikut dikirim, jadi tidak perlu diatur di dashboard Midtrans.
        if (str_starts_with($webhook = route('midtrans.webhook'), 'https://')) {
            $request->withHeader('X-Override-Notification', $webhook);
        }

        $answer = $this->attempt(fn (): Response => $request->post($this->host('app').'/snap/v1/transactions', [
            'transaction_details' => ['order_id' => $order->code, 'gross_amount' => $order->amount],
            'item_details' => [[
                'id' => "plan-{$order->plan_id}",
                'price' => $order->amount,
                'quantity' => 1,
                'name' => Str::limit(str_replace('|', ' ', $order->label()), 47),
            ]],
            'customer_details' => ['first_name' => Str::limit($payer->name, 100, ''), 'email' => $payer->email],
            'enabled_payments' => self::METHODS,
            'credit_card' => ['secure' => true],
            'callbacks' => ['finish' => $returnUrl],
            'expiry' => [
                'start_time' => $order->created_at->copy()->setTimezone('Asia/Jakarta')->format('Y-m-d H:i:s O'),
                'unit' => 'minutes',
                'duration' => (int) round($order->created_at->diffInMinutes($order->expires_at)),
            ],
        ]));

        return $answer['redirect_url'] ?? $this->fail('jawaban tanpa redirect_url', $answer);
    }

    /** @return array<string, mixed>|null null jika pelanggan belum memilih cara bayar */
    public function status(PaymentOrder $order): ?array
    {
        $answer = $this->attempt(fn (): Response => $this->http()->get($this->host('api')."/v2/{$order->code}/status"));

        return match (true) {
            $this->code($answer) === 404 => null,
            ($answer['order_id'] ?? null) !== $order->code, ! isset($answer['transaction_status']) => $this->fail('jawaban status tidak dikenal', $answer),
            default => $answer,
        };
    }

    /** Menutup tagihan yang belum dibayar. Hasilnya selalu dipastikan lagi lewat status(). */
    public function expire(PaymentOrder $order): void
    {
        $this->attempt(fn (): Response => $this->http()->send('POST', $this->host('api')."/v2/{$order->code}/expire"));
    }

    /** Untuk crm:check: pesanan yang tidak ada dijawab 404 hanya kalau kuncinya diterima. */
    public function acceptsKey(): bool
    {
        try {
            return $this->code($this->attempt(fn (): Response => $this->http()->get($this->host('api').'/v2/crm-check/status'))) === 404;
        } catch (BillingError) {
            return false;
        }
    }

    private function host(string $name): string
    {
        return "https://{$name}".($this->live ? '' : '.sandbox').'.midtrans.com';
    }

    private function http(): PendingRequest
    {
        return Http::withBasicAuth($this->serverKey, '')->acceptJson()->connectTimeout(5)->timeout(15);
    }

    /**
     * @param  callable(): Response  $request
     * @return array<string, mixed>
     */
    private function attempt(callable $request): array
    {
        try {
            $response = $request();
        } catch (ConnectionException $exception) {
            $this->fail($exception->getMessage());
        }

        $answer = $response->json();
        $answer = is_array($answer) ? $answer : [];
        $code = $this->code($answer) ?? $response->status();

        // Kode 4xx selain ini berarti pesanannya tidak ada, sudah lewat, atau sudah selesai.
        if (in_array($code, [400, 401, 402, 403, 429], true) || $code >= 500 || $response->serverError()) {
            $this->fail("kode {$code}", $answer);
        }

        return $answer + ['status_code' => $code];
    }

    /** API status menjawab HTTP 200 dan menaruh kode aslinya di dalam isi. */
    private function code(array $answer): ?int
    {
        return isset($answer['status_code']) ? (int) $answer['status_code'] : null;
    }

    private function fail(string $reason, array $answer = []): never
    {
        Log::error("Midtrans: {$reason}", ['pesan' => $answer['status_message'] ?? $answer['error_messages'] ?? null]);

        throw BillingError::unavailable();
    }
}
