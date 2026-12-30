<?php

namespace App\Console\Commands;

use App\Enums\BroadcastStatus;
use App\Models\Broadcast;
use App\Models\Workspace;
use App\Support\Broadcasts\BroadcastSender;
use App\Support\CurrentWorkspace;
use Illuminate\Console\Command;
use Throwable;

/** Mengirim broadcast WhatsApp yang sudah waktunya, bergiliran antar perusahaan. Dijalankan scheduler tiap menit. */
class SendBroadcasts extends Command
{
    /** Selesai sebelum scheduler menjalankannya lagi. */
    private const SECONDS = 50;

    protected $signature = 'crm:broadcast';

    protected $description = 'Kirim broadcast WhatsApp yang sudah waktunya';

    public function handle(CurrentWorkspace $current, BroadcastSender $sender): int
    {
        $deadline = microtime(true) + self::SECONDS;
        $isOutOfTime = fn (): bool => microtime(true) >= $deadline;
        $broken = [];

        do {
            $isBusy = false;

            $due = Broadcast::withoutGlobalScopes()
                ->with(['workspace', 'user.workspaces'])
                ->whereIn('status', BroadcastStatus::RUNNING)
                ->where('next_at', '<=', now())
                ->whereIn('workspace_id', Workspace::accessible()->select('id'))
                ->whereKeyNot($broken)
                ->orderBy('next_at')
                ->orderBy('id')
                ->get();

            foreach ($due as $broadcast) {
                if ($isOutOfTime()) {
                    break;
                }

                try {
                    $isBusy = $current->run($broadcast->workspace, fn (): bool => $sender->step($broadcast, $isOutOfTime)) || $isBusy;
                } catch (Throwable $exception) {
                    // Satu broadcast yang rusak tidak boleh menahan broadcast perusahaan lain.
                    report($exception);
                    $broken[] = $broadcast->id;
                }
            }
        } while ($isBusy && ! $isOutOfTime());

        return $broken ? self::FAILURE : self::SUCCESS;
    }
}
