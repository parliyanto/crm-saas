<?php

namespace App\Filament\Resources\Tickets\Pages;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Filament\Resources\Tickets\TicketResource;
use App\Models\Ticket;
use App\Support\CurrentWorkspace;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ListTickets extends ListRecords
{
    /** Batas waktu terlama yang bisa diatur: 30 hari. */
    private const MAX_HOURS = 720;

    protected static string $resource = TicketResource::class;

    public function getSubheading(): ?string
    {
        $visible = Ticket::visibleTo(auth()->user());
        $done = $visible->clone()->where('status', TicketStatus::Done)->where('resolved_at', '>=', now()->subDays(30));
        $count = $done->count();

        return collect([
            $visible->clone()->active()->count().' perlu dikerjakan, '.$visible->clone()->overdue()->count().' terlambat.',
            $count > 0 ? "30 hari terakhir: {$count} selesai, ".round($done->whereColumn('resolved_at', '<=', 'due_at')->count() / $count * 100).'% tepat waktu.' : null,
        ])->filter()->join(' ');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('hours')
                ->label('Atur batas waktu')
                ->icon(Heroicon::OutlinedClock)
                ->color('gray')
                ->visible(fn (): bool => (bool) auth()->user()->currentRole()?->managesAllRecords())
                ->modalDescription('Dihitung sejak tiket dibuat, siang dan malam. Hanya berlaku untuk tiket baru atau yang prioritasnya diganti.')
                ->modalSubmitActionLabel('Simpan')
                ->modalWidth('md')
                ->fillForm(fn (): array => app(CurrentWorkspace::class)->get()->ticketHours())
                ->schema(array_map(
                    fn (TicketPriority $priority): TextInput => TextInput::make($priority->value)
                        ->label($priority->getLabel())
                        ->suffix('jam')
                        ->integer()
                        ->minValue(1)
                        ->maxValue(self::MAX_HOURS)
                        ->required(),
                    TicketPriority::cases(),
                ))
                ->action(function (array $data): void {
                    app(CurrentWorkspace::class)->get()->forceFill(['ticket_hours' => array_map(intval(...), $data)])->save();
                    Notification::make()->success()->title('Batas waktu disimpan')->send();
                }),
            CreateAction::make(),
        ];
    }

    public function getTabs(): array
    {
        return [
            'active' => Tab::make('Perlu dikerjakan')->modifyQueryUsing(fn (Builder $query) => $query->active()->orderBy('due_at')),
            'waiting' => Tab::make('Menunggu pelanggan')->modifyQueryUsing(fn (Builder $query) => $query->where('status', TicketStatus::Waiting)->orderBy('waiting_since')),
            'done' => Tab::make('Selesai')->modifyQueryUsing(fn (Builder $query) => $query->where('status', TicketStatus::Done)->orderByDesc('resolved_at')),
            'all' => Tab::make('Semua')->modifyQueryUsing(fn (Builder $query) => $query->orderByDesc('number')),
        ];
    }
}
