<?php

namespace App\Support\Billing;

use App\Enums\OrderStatus;
use App\Filament\Pages\Subscription;
use App\Models\Payment;
use App\Models\PaymentOrder;
use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\PaymentProblem;
use App\Notifications\PaymentReceived;
use App\Support\CurrentWorkspace;
use App\Support\LocalTime;
use App\Support\Rupiah;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Pembayaran langganan secara online. Uang hanya dianggap masuk kalau Midtrans sendiri yang
 * menjawab begitu saat ditanya; isi notifikasi dan alamat kembali tidak pernah dipercaya.
 */
class Checkout
{
    public const MONTHS = [1, 3, 6, 12];

    private const VALID_HOURS = 24;

    public function __construct(private readonly Midtrans $gateway) {}

    /** null jika pembayaran online tidak ditawarkan di server ini. */
    public static function make(): ?self
    {
        $gateway = Midtrans::make();

        return $gateway ? new self($gateway) : null;
    }

    public function mode(): string
    {
        return $this->gateway->mode();
    }

    /** Pembayaran yang masih menunggu; satu perusahaan hanya boleh punya satu. */
    public function openOrder(Workspace $workspace): ?PaymentOrder
    {
        return PaymentOrder::withoutGlobalScopes()
            ->where('workspace_id', $workspace->getKey())
            ->open($this->mode())
            ->latest('id')
            ->first();
    }

    /** Alasan paket ini belum bisa dibayar online, atau null jika bisa. */
    public function refusal(Workspace $workspace, Plan $plan): ?string
    {
        return $this->unsuitable($workspace, $plan) ?? $this->conflict($workspace, $plan);
    }

    /** Biaya naik ke paket ini sekarang juga, atau null jika tidak bisa. Menjelang akhir, pelanggan cukup membeli periode baru. */
    public function upgradeCost(Workspace $workspace, Plan $plan): ?int
    {
        return $this->unsuitable($workspace, $plan) === null && $this->conflict($workspace, $plan) !== null
            ? $workspace->upgradeCost($plan)
            : null;
    }

    private function unsuitable(Workspace $workspace, Plan $plan): ?string
    {
        return match (true) {
            $workspace->isSuspended() => 'Akses perusahaan sedang dinonaktifkan.',
            $workspace->isBeingDeleted() => 'Perusahaan ini menunggu dihapus.',
            ! $plan->is_active, $plan->price < 1 => 'Paket ini tidak ditawarkan.',
            $plan->max_users !== null && $workspace->users()->count() > $plan->max_users => "Tim Anda lebih dari {$plan->max_users} orang.",
            default => null,
        };
    }

    /**
     * Masa aktif yang tersisa ikut pindah ke paket yang dibayar. Kalau sisanya masih panjang, pelanggan
     * bisa rugi, atau mendapat paket mahal dengan harga murah. Jadi hanya bisa menjelang akhir,
     * atau dengan membayar selisihnya (lihat upgradeCost).
     */
    private function conflict(Workspace $workspace, Plan $plan): ?string
    {
        if ($workspace->active_until === null) {
            return 'Perusahaan Anda tidak punya batas waktu.';
        }

        $changesAfter = $workspace->active_until->subDays(Subscription::REMIND_DAYS);

        return $workspace->plan_id !== null
            && $workspace->plan_id !== $plan->getKey()
            && $changesAfter->gt(LocalTime::today())
                ? "Pindah ke paket ini bisa mulai {$changesAfter->translatedFormat('j F Y')}. Perlu lebih cepat? Hubungi ".(config('crm.support_contact') ?: 'kami').'.'
                : null;
    }

    /** @param int $months Payment::UPGRADE untuk naik paket tanpa menambah masa aktif */
    public function start(Workspace $workspace, Plan $plan, int $months, User $payer): PaymentOrder
    {
        $order = DB::transaction(function () use ($workspace, $plan, $months): PaymentOrder {
            // Dikunci, supaya dua klik bersamaan tidak membuat dua tagihan.
            $fresh = Workspace::lockForUpdate()->findOrFail($workspace->getKey());
            $isUpgrade = $months === Payment::UPGRADE;
            $amount = $isUpgrade ? $this->upgradeCost($fresh, $plan) : $plan->price * $months;
            $refusal = $isUpgrade
                ? ($amount === null ? ($this->unsuitable($fresh, $plan) ?? 'Langganan Anda sudah berubah. Pilih paketnya sekali lagi.') : null)
                : $this->refusal($fresh, $plan);

            if ($refusal) {
                throw new BillingError($refusal);
            }

            if ($open = $this->openOrder($fresh)) {
                return $open->url && [$open->plan_id, $open->months, $open->amount] === [$plan->getKey(), $months, $amount]
                    ? $open
                    : throw new BillingError('Masih ada pembayaran yang menunggu. Selesaikan atau batalkan dulu.');
            }

            return app(CurrentWorkspace::class)->run($fresh, fn (): PaymentOrder => PaymentOrder::create([
                'plan_id' => $plan->getKey(),
                'plan_name' => $plan->name,
                'months' => $months,
                'amount' => $amount,
                'code' => 'CRM-'.Str::ulid(),
                'mode' => $this->mode(),
                'upgrade_from_plan_id' => $isUpgrade ? $fresh->plan_id : null,
                'upgrade_until' => $isUpgrade ? $fresh->active_until->toDateString() : null,
                'expires_at' => now()->addHours(self::VALID_HOURS),
            ]));
        });

        if ($order->url === null) {
            try {
                $order->update(['url' => $this->gateway->create($order, $payer, route('billing.show', [$workspace, $order]))]);
            } catch (BillingError $error) {
                $order->delete(); // Belum ada yang memegang tautannya.

                throw $error;
            }
        }

        return $order;
    }

    /** Menanyakan keadaan terbaru ke Midtrans. Aman dipanggil berkali-kali dan bersamaan. */
    public function check(PaymentOrder $order): PaymentOrder
    {
        // Pesanan percobaan tidak dikenal akun sungguhan, dan sebaliknya.
        if ($order->mode !== $this->mode()) {
            return $order;
        }

        $answer = $this->gateway->status($order);

        DB::transaction(function () use ($order, $answer): void {
            $fresh = PaymentOrder::withoutGlobalScopes()->lockForUpdate()->with('workspace')->findOrFail($order->getKey());

            app(CurrentWorkspace::class)->run($fresh->workspace, function () use ($fresh, $answer): void {
                $fresh->checked_at = now();
                $answer === null ? $this->applyNothingYet($fresh) : $this->apply($fresh, $answer);
                $fresh->save();
            });
        });

        return $order->refresh();
    }

    public function cancel(PaymentOrder $order): PaymentOrder
    {
        if ($order->mode === $this->mode()) {
            $this->gateway->expire($order);
            $this->check($order); // Bisa saja baru saja dibayar.
        }

        DB::transaction(function () use ($order): void {
            $fresh = PaymentOrder::withoutGlobalScopes()->lockForUpdate()->findOrFail($order->getKey());

            if ($fresh->status !== OrderStatus::Paid) {
                $fresh->update(['status' => OrderStatus::Cancelled]);
            }
        });

        return $order->refresh();
    }

    private function applyNothingYet(PaymentOrder $order): void
    {
        if ($order->status === OrderStatus::Pending && $order->expires_at->isPast()) {
            $order->status = OrderStatus::Expired;
        }
    }

    /** @param array<string, mixed> $answer */
    private function apply(PaymentOrder $order, array $answer): void
    {
        $status = strtolower((string) $answer['transaction_status']);
        $fraud = strtolower((string) ($answer['fraud_status'] ?? 'accept'));
        $order->method = Str::limit((string) ($answer['payment_type'] ?? ''), 50, '') ?: $order->method;

        match (true) {
            in_array($status, ['settlement', 'capture'], true) && $fraud === 'accept' => $this->applyPaid($order, $answer),
            $status === 'capture' && $fraud === 'challenge' => $this->flag($order, 'Midtrans menandai kartu ini mencurigakan. Terima atau tolak transaksinya di dashboard Midtrans.'),
            in_array($status, ['refund', 'partial_refund'], true) => $this->flag($order, 'Dana dikembalikan ke pelanggan lewat Midtrans. Kalau langganannya ikut batal, batalkan juga pembayarannya di menu Pembayaran.'),
            in_array($status, ['chargeback', 'partial_chargeback'], true) => $this->flag($order, 'Pemilik kartu menyanggah pembayaran ini, jadi dananya ditarik. Periksa di dashboard Midtrans.'),
            $order->status === OrderStatus::Paid => null,
            $status === 'expire' => $order->status = OrderStatus::Expired,
            in_array($status, ['cancel', 'failure'], true) => $order->status = OrderStatus::Cancelled,
            // Ditolak (deny) belum selesai: pelanggan masih bisa mencoba lagi di halaman yang sama.
            default => null,
        };
    }

    /** @param array<string, mixed> $answer */
    private function applyPaid(PaymentOrder $order, array $answer): void
    {
        if ($order->status === OrderStatus::Paid) {
            return;
        }

        if ((int) round((float) ($answer['gross_amount'] ?? 0)) !== $order->amount) {
            $this->flag($order, 'Jumlah di Midtrans ('.Rupiah::format($answer['gross_amount'] ?? 0).') berbeda dari tagihan. Masa aktif belum diperpanjang.');

            return;
        }

        $order->fill(['status' => OrderStatus::Paid, 'paid_at' => now()]);
        $plan = $order->plan;
        $workspace = Workspace::lockForUpdate()->findOrFail($order->workspace_id);

        // Langganannya bisa berubah sejak tagihan dibuat. Uangnya sudah masuk, jadi pemilik yang memutuskan.
        if ($order->isUpgrade() ? ! $this->stillUpgrades($workspace, $order) : $this->conflict($workspace, $plan) !== null) {
            $this->flag($order, 'Sudah dibayar, tetapi langganan perusahaan berubah sejak tagihan dibuat. Paket dan masa aktifnya belum diubah; atur lewat menu Perusahaan.');

            return;
        }

        $note = "Online, {$order->methodLabel()} ({$order->code})";
        $payment = $order->isUpgrade()
            ? $workspace->recordUpgrade($plan, $order->amount, LocalTime::today(), $note)
            : $workspace->recordPayment($plan, $order->months, $order->amount, LocalTime::today(), $note);
        $order->payment_id = $payment->getKey();

        if ($workspace->isSuspended()) {
            $this->flag($order, 'Sudah dibayar dan berlaku, tetapi perusahaan ini masih dinonaktifkan.');
        } elseif ($workspace->isBeingDeleted()) {
            $this->flag($order, 'Sudah dibayar, tetapi perusahaan ini menunggu dihapus. Hubungi adminnya.');
        }

        Notification::send($workspace->billingContacts(), new PaymentReceived(
            workspaceName: $workspace->name,
            item: $order->label(),
            amount: Rupiah::format($order->amount),
            activeUntil: $payment->period_end->translatedFormat('j F Y'),
            url: Subscription::getUrl(panel: 'app', tenant: $workspace),
        ));
    }

    /** Biayanya hanya benar untuk paket asal dan tanggal berakhir yang sama. */
    private function stillUpgrades(Workspace $workspace, PaymentOrder $order): bool
    {
        return $workspace->plan_id === $order->upgrade_from_plan_id
            && $workspace->active_until?->toDateString() === $order->upgrade_until->toDateString()
            && $workspace->upgradeCost($order->plan) !== null;
    }

    /** Kabar yang sama tidak dikirim dua kali, walau Midtrans mengulang notifikasinya. */
    private function flag(PaymentOrder $order, string $problem): void
    {
        if ($order->problem === $problem) {
            return;
        }

        $order->fill(['problem' => $problem, 'resolved_at' => null]);

        Notification::send(
            User::where('is_platform_owner', true)->get(),
            new PaymentProblem($order->workspace->name, $order->label(), Rupiah::format($order->amount), $problem),
        );
    }
}
