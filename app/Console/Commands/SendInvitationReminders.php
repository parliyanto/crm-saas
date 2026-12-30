<?php

namespace App\Console\Commands;

use App\Models\Invitation;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Console\Command;
use Throwable;

/** Email pengingat ke orang yang belum menerima undangannya: setelah 3 hari, dan menjelang tautannya kedaluwarsa. */
class SendInvitationReminders extends Command
{
    protected $signature = 'crm:remind-invitations';

    protected $description = 'Ingatkan orang yang belum menerima undangan';

    public function handle(CurrentWorkspace $current): int
    {
        $sent = 0;
        $failed = false;
        $workspaces = Workspace::accessible()->whereIn('id', Invitation::withoutGlobalScopes()->needsReminder()->select('workspace_id'))->get();

        foreach ($workspaces as $workspace) {
            // Kalau kuotanya penuh, undangannya pasti ditolak. Diingatkan begitu ada tempat lagi.
            if ($workspace->isFull()) {
                continue;
            }

            $current->run($workspace, function () use (&$sent, &$failed): void {
                foreach (Invitation::needsReminder()->with(['workspace', 'inviter.workspaces'])->get() as $invitation) {
                    try {
                        $sent += (int) $invitation->remind();
                    } catch (Throwable $exception) {
                        // Satu alamat bermasalah tidak menahan yang lain; yang gagal dicoba lagi berikutnya.
                        report($exception);
                        $failed = true;
                    }
                }
            });
        }

        $this->info("{$sent} pengingat undangan dikirim.");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
