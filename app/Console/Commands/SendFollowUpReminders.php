<?php

namespace App\Console\Commands;

use App\Filament\Resources\Activities\ActivityResource;
use App\Models\Activity;
use App\Models\Scopes\WorkspaceScope;
use App\Models\Ticket;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Support\TicketNotifier;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/** Mengirim notifikasi lonceng saat follow-up jatuh tempo atau tiket lewat batas waktu. Dijalankan scheduler tiap menit. */
class SendFollowUpReminders extends Command
{
    protected $signature = 'crm:remind';

    protected $description = 'Ingatkan follow-up dan tiket yang sudah jatuh tempo';

    public function handle(CurrentWorkspace $current): int
    {
        // Yang terlewat lebih dari sehari (misalnya server mati) cukup terlihat di daftar Follow-up.
        $due = Activity::withoutGlobalScopes()
            ->whereNull('completed_at')
            ->whereNull('reminded_at')
            ->whereBetween('due_at', [now()->subDay(), now()]);

        $tickets = Ticket::withoutGlobalScopes([WorkspaceScope::class])
            ->active()
            ->whereNull('reminded_at')
            ->whereBetween('due_at', [now()->subDay(), now()]);

        $workspaces = Workspace::accessible()
            ->where(fn (Builder $query) => $query
                ->whereIn('id', $due->select('workspace_id'))
                ->orWhereIn('id', $tickets->select('workspace_id')))
            ->get();
        $sent = 0;

        foreach ($workspaces as $workspace) {
            $sent += $current->run($workspace, fn (): int => $this->remind($workspace) + $this->remindTickets());
        }

        $this->info("{$sent} pengingat dikirim.");

        return self::SUCCESS;
    }

    private function remind(Workspace $workspace): int
    {
        $sent = 0;

        Activity::planned()
            ->whereNull('reminded_at')
            ->whereBetween('due_at', [now()->subDay(), now()])
            ->with(['owner.workspaces', 'contact', 'deal'])
            ->eachById(function (Activity $activity) use ($workspace, &$sent): void {
                // Ditandai lebih dulu, supaya dua proses bersamaan tidak mengirim dobel.
                $claimed = Activity::whereKey($activity->id)->whereNull('reminded_at')->toBase()->update(['reminded_at' => now()]);

                if (! $claimed || ! $activity->owner?->roleIn($workspace)) {
                    return;
                }

                Notification::make()
                    ->title(e("Follow-up: {$activity->title}"))
                    ->body(collect([$activity->contact?->name, $activity->deal?->title])->filter()->map(e(...))->join(' · '))
                    ->icon($activity->type->getIcon())
                    ->actions([
                        Action::make('open')
                            ->label('Buka Follow-up')
                            ->url(ActivityResource::getUrl(panel: 'app', tenant: $workspace))
                            ->markAsRead(),
                    ])
                    ->sendToDatabase($activity->owner);

                $sent++;
            });

        return $sent;
    }

    private function remindTickets(): int
    {
        $sent = 0;

        Ticket::active()
            ->whereNull('reminded_at')
            ->whereBetween('due_at', [now()->subDay(), now()])
            ->with(['owner.workspaces', 'contact'])
            ->eachById(function (Ticket $ticket) use (&$sent): void {
                $claimed = Ticket::whereKey($ticket->id)->whereNull('reminded_at')->toBase()->update(['reminded_at' => now()]);

                if ($claimed && TicketNotifier::overdue($ticket)) {
                    $sent++;
                }
            });

        return $sent;
    }
}
