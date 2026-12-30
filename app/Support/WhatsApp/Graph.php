<?php

namespace App\Support\WhatsApp;

use App\Models\Chat;
use App\Models\WhatsAppConnection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Panggilan ke WhatsApp Cloud API. Semua kegagalan menjadi GraphError. */
class Graph
{
    private const URL = 'https://graph.facebook.com/v27.0/';

    public function __construct(protected readonly WhatsAppConnection $connection) {}

    /** @return array{display_phone: ?string, verified_name: ?string} */
    public function phone(): array
    {
        $phone = $this->get($this->connection->phone_number_id, ['fields' => 'display_phone_number,verified_name']);

        return ['display_phone' => $phone['display_phone_number'] ?? null, 'verified_name' => $phone['verified_name'] ?? null];
    }

    /** Nomor baru harus didaftarkan sekali sebelum bisa mengirim. */
    public function register(string $pin): void
    {
        $this->post("{$this->connection->phone_number_id}/register", ['messaging_product' => 'whatsapp', 'pin' => $pin]);
    }

    /** Meminta Meta mengirim pesan masuk akun ini ke app pemilik token. */
    public function subscribe(): void
    {
        $this->post("{$this->connection->business_account_id}/subscribed_apps");
    }

    /**
     * @param  array<string, mixed>  $content
     * @return string ID pesan
     */
    public function send(Chat $chat, array $content): string
    {
        $answer = $this->post("{$this->connection->phone_number_id}/messages", [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            ...($chat->wa_id !== null ? ['to' => $chat->phone()] : ['recipient' => $chat->wa_user_id]),
            ...$content,
        ]);

        return $answer['messages'][0]['id'] ?? throw GraphError::from([]);
    }

    /** @return list<array<string, mixed>> */
    public function templates(): array
    {
        return $this->get("{$this->connection->business_account_id}/message_templates", [
            'fields' => 'name,language,status,category,components,parameter_format',
            'status' => 'APPROVED',
            'limit' => 200,
        ])['data'] ?? [];
    }

    /** Batas pelanggan yang boleh dihubungi lebih dulu dalam 24 jam. Null kalau tanpa batas atau tidak diketahui. */
    public function messagingLimit(): ?int
    {
        $tier = (string) ($this->get($this->connection->phone_number_id, ['fields' => 'whatsapp_business_manager_messaging_limit'])['whatsapp_business_manager_messaging_limit'] ?? '');

        return preg_match('/^TIER_(\d+)(K?)$/', $tier, $match) ? (int) $match[1] * ($match[2] === 'K' ? 1000 : 1) : null;
    }

    /** @return string ID berkas, berlaku 30 hari */
    public function upload(string $path, string $mime, string $name): string
    {
        $answer = $this->attempt(fn (): Response => $this->http()
            ->timeout(60)
            ->withQueryParameters($this->proof())
            ->attach('file', (string) file_get_contents($path), $name, ['Content-Type' => $mime])
            ->post(self::URL."{$this->connection->phone_number_id}/media", ['messaging_product' => 'whatsapp', 'type' => $mime]), GraphError::notUploaded(...));

        return $answer->json('id') ?? throw GraphError::notUploaded();
    }

    /** @return array{url: string, size: int} alamatnya hanya berlaku 5 menit */
    public function media(string $id): array
    {
        $media = $this->get($id, ['phone_number_id' => $this->connection->phone_number_id]);

        return ['url' => $media['url'] ?? throw GraphError::from([]), 'size' => (int) ($media['file_size'] ?? 0)];
    }

    public function download(string $url, string $path): void
    {
        $this->attempt(fn (): Response => $this->http()->timeout(45)->sink($path)->get($url));
    }

    /** @return array<string, mixed> */
    private function get(string $path, array $query = []): array
    {
        return $this->attempt(fn (): Response => $this->http()->get(self::URL.$path, [...$query, ...$this->proof()]))->json() ?? [];
    }

    /** @return array<string, mixed> */
    private function post(string $path, array $body = []): array
    {
        return $this->attempt(fn (): Response => $this->http()
            ->withQueryParameters($this->proof())
            ->send('POST', self::URL.$path, $body ? ['json' => $body] : []))->json() ?? [];
    }

    private function http(): PendingRequest
    {
        return Http::withToken($this->connection->access_token)->acceptJson()->connectTimeout(5)->timeout(20);
    }

    /** Meta menolak kalau app secret-nya salah, jadi kesalahannya ketahuan saat menghubungkan. */
    private function proof(): array
    {
        return ['appsecret_proof' => hash_hmac('sha256', $this->connection->access_token, $this->connection->app_secret)];
    }

    /**
     * @param  callable(): Response  $request
     * @param  (callable(): GraphError)|null  $noAnswer
     */
    private function attempt(callable $request, ?callable $noAnswer = null): Response
    {
        try {
            $response = $request();
        } catch (ConnectionException $exception) {
            throw match (true) {
                $noAnswer !== null => $noAnswer(),
                // 6: alamatnya tidak ketemu, 7: tidak tersambung. Selain itu pesannya bisa saja sudah sampai.
                (bool) preg_match('/cURL error [67]:/', $exception->getMessage()) => GraphError::unreachable(),
                default => GraphError::noAnswer(),
            };
        }

        if ($response->successful()) {
            $this->rememberTokenError(null);

            return $response;
        }

        $error = $response->json('error');
        $error = GraphError::from(is_array($error) ? $error : []);

        if ($error->isTokenProblem()) {
            $this->rememberTokenError($error->getMessage());
        }

        throw $error;
    }

    private function rememberTokenError(?string $message): void
    {
        if ($this->connection->exists && $this->connection->token_error !== $message) {
            $this->connection->update(['token_error' => $message]);
        }
    }
}
