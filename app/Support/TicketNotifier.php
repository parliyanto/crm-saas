<?php

namespace App\Support;

use App\Filament\Resources\Tickets\TicketResource;
use App\Models\Ticket;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/** Pemberitahuan lonceng ke penanggung jawab tiket. */
class TicketNotifier
{
    /** Tidak dikirim kalau orangnya sendiri yang membuat atau mengambil tiketnya. */
    public static function assigned(Ticket $ticket): void
    {
        if ($ticket->owner_id !== auth()->id()) {
            self::send($ticket, 'Tiket untuk Anda');
        }
    }

    public static function replied(Ticket $ticket): void
    {
        self::send($ticket, 'Pelanggan sudah membalas');
    }

    public static function overdue(Ticket $ticket): bool
    {
        return self::send($ticket, 'Tiket lewat batas waktu');
    }

    private static function send(Ticket $ticket, string $title): bool
    {
        $workspace = app(CurrentWorkspace::class)->get();

        if ($workspace->isBlocked() || ! $ticket->owner?->roleIn($workspace)) {
            return false;
        }

        Notification::make()
            ->title(e("{$title}: {$ticket->code()}"))
            ->body(e("{$ticket->subject} · {$ticket->contact->name}"))
            ->icon(Heroicon::OutlinedLifebuoy)
            ->actions([
                Action::make('open')
                    ->label('Buka tiket')
                    ->url(TicketResource::getUrl('edit', ['record' => $ticket], panel: 'app', tenant: $workspace))
                    ->markAsRead(),
            ])
            ->sendToDatabase($ticket->owner);

        return true;
    }
}
