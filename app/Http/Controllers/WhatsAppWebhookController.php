<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessWhatsAppWebhook;
use App\Models\WhatsAppConnection;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Dipanggil server Meta, tanpa login. */
class WhatsAppWebhookController extends Controller
{
    /** Meta memastikan alamat ini benar milik kita. (PHP mengubah "hub.mode" menjadi "hub_mode".) */
    public function verify(Request $request, string $token): Response
    {
        $connection = $this->connection($token);

        abort_unless(
            $request->query('hub_mode') === 'subscribe'
                && hash_equals($connection->verify_token, (string) $request->string('hub_verify_token')),
            403,
        );

        $this->touch($connection, ['verified_at' => now()]);

        return response((string) $request->string('hub_challenge'))->header('Content-Type', 'text/plain');
    }

    public function receive(Request $request, string $token): Response
    {
        $connection = $this->connection($token);
        $signature = 'sha256='.hash_hmac('sha256', $request->getContent(), $connection->app_secret);

        if (! hash_equals($signature, (string) $request->header('X-Hub-Signature-256'))) {
            $this->touch($connection, ['rejected_at' => now()]);
            abort(403);
        }

        $this->touch($connection, ['received_at' => now()]);
        ProcessWhatsAppWebhook::dispatch($connection->getKey(), $request->json()->all());

        return response('OK');
    }

    private function connection(string $token): WhatsAppConnection
    {
        return WhatsAppConnection::withoutGlobalScopes()->where('webhook_token', $token)->firstOrFail();
    }

    /** @param array<string, mixed> $columns */
    private function touch(WhatsAppConnection $connection, array $columns): void
    {
        WhatsAppConnection::withoutGlobalScopes()->whereKey($connection->getKey())->toBase()->update($columns);
    }
}
