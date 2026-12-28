<?php

namespace App\Support;

use App\Enums\ApprovalStatus;
use App\Enums\Role;
use App\Filament\Resources\Quotes\QuoteResource;
use App\Models\QuoteApproval;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;

/** Pemberitahuan lonceng untuk persetujuan diskon. */
class QuoteApprovalNotifier
{
    /** Ke semua manajer dan admin. */
    public static function requested(QuoteApproval $approval): void
    {
        $deciders = $approval->workspace->users()
            ->wherePivotIn('role', [Role::Admin->value, Role::Manager->value])
            ->whereKeyNot($approval->requested_by)
            ->get();

        self::send($approval, $deciders, 'Minta persetujuan diskon', "Diskon {$approval->amount()} · {$approval->requester?->name}: {$approval->reason}");
    }

    /** Ke yang meminta. Kalau penawarannya sudah pindah tangan, ke penanggung jawabnya sekarang. */
    public static function decided(QuoteApproval $approval): void
    {
        $quote = $approval->quote;
        $recipient = $approval->requester?->can('view', $quote) ? $approval->requester : $quote->owner;

        if (! $recipient?->can('view', $quote) || $recipient->is($approval->decider)) {
            return;
        }

        self::send(
            $approval,
            collect([$recipient]),
            $approval->status === ApprovalStatus::Approved ? 'Diskon disetujui' : 'Diskon ditolak',
            "Diskon {$approval->amount()} · {$approval->decider?->name}".($approval->note ? ": {$approval->note}" : ''),
        );
    }

    /** @param Collection<int, User> $users */
    private static function send(QuoteApproval $approval, Collection $users, string $title, string $body): void
    {
        $workspace = $approval->workspace;

        if ($users->isEmpty() || $workspace->isBlocked()) {
            return;
        }

        Notification::make()
            ->title(e("{$title}: {$approval->quote->number}"))
            ->body(e(str($body)->limit(200)))
            ->icon(Heroicon::OutlinedReceiptPercent)
            ->actions([
                Action::make('open')
                    ->label('Buka penawaran')
                    ->url(QuoteResource::getUrl('view', ['record' => $approval->quote], panel: 'app', tenant: $workspace))
                    ->markAsRead(),
            ])
            ->sendToDatabase($users);
    }
}
