<?php

namespace App\Jobs;

use App\Models\WhatsAppConnection;
use App\Support\CurrentWorkspace;
use App\Support\WhatsApp\Inbox;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessWhatsAppWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @param array<string, mixed> $payload */
    public function __construct(private readonly int $connectionId, private readonly array $payload) {}

    public function handle(CurrentWorkspace $current, Inbox $inbox): void
    {
        $connection = WhatsAppConnection::withoutGlobalScopes()->with('workspace')->find($this->connectionId);

        if (! $connection) {
            return;
        }

        $isComplete = $current->run($connection->workspace, function () use ($connection, $inbox): bool {
            $isComplete = true;

            foreach (collect($this->payload['entry'] ?? [])->pluck('changes')->flatten(1) as $change) {
                // Satu app Meta bisa punya beberapa nomor; yang lain bukan urusan sambungan ini.
                if ((string) data_get($change, 'value.metadata.phone_number_id') !== $connection->phone_number_id) {
                    continue;
                }

                match ($change['field'] ?? null) {
                    'messages' => $isComplete = $inbox->receive($change['value']) && $isComplete,
                    'user_preferences' => $inbox->preferences($change['value']),
                    default => null,
                };
            }

            return $isComplete;
        });

        // Kabar "sampai" kadang lebih cepat dari pencatatan pesannya sendiri.
        if (! $isComplete && $this->attempts() < 3) {
            $this->release(5);
        }
    }
}
