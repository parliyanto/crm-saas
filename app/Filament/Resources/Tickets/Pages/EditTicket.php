<?php

namespace App\Filament\Resources\Tickets\Pages;

use App\Enums\TicketStatus;
use App\Filament\Pages\Chats;
use App\Filament\Resources\Tickets\RelationManagers\NotesRelationManager;
use App\Filament\Resources\Tickets\TicketResource;
use App\Filament\Support\HistoryAction;
use App\Models\Chat;
use App\Models\Ticket;
use App\Support\WhatsApp\GraphError;
use App\Support\WhatsApp\Messenger;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;

class EditTicket extends EditRecord
{
    protected static string $resource = TicketResource::class;

    public function getTitle(): string
    {
        return "{$this->ticket()->code()} {$this->ticket()->subject}";
    }

    public function getBreadcrumb(): string
    {
        return $this->ticket()->code();
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->statusAction('start', TicketStatus::Progress, [TicketStatus::Open, TicketStatus::Waiting])
                ->label(fn (): string => $this->ticket()->status === TicketStatus::Waiting ? 'Lanjutkan' : 'Kerjakan')
                ->icon(Heroicon::OutlinedPlay),
            $this->solveAction(),
            $this->statusAction('wait', TicketStatus::Waiting, TicketStatus::ACTIVE)
                ->label('Menunggu pelanggan')
                ->icon(Heroicon::OutlinedPause)
                ->color('gray'),
            $this->statusAction('reopen', TicketStatus::Progress, [TicketStatus::Done])
                ->label('Buka lagi')
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('gray'),
            Action::make('chat')
                ->label('Buka chat')
                ->icon(Heroicon::OutlinedChatBubbleLeftRight)
                ->color('gray')
                ->visible(fn (): bool => $this->chat() !== null)
                ->url(fn (): string => Chats::getUrl(['chat' => $this->chat()->getKey()])),
            HistoryAction::make(),
            DeleteAction::make(),
            RestoreAction::make(),
        ];
    }

    /** @param list<TicketStatus> $from */
    private function statusAction(string $name, TicketStatus $status, array $from): Action
    {
        return Action::make($name)
            ->authorize('update')
            ->visible(fn (): bool => ! $this->ticket()->trashed() && in_array($this->ticket()->status, $from, true))
            ->action(function () use ($status): void {
                $this->ticket()->update(['status' => $status]);
                $this->showChanges();
            });
    }

    private function solveAction(): Action
    {
        return Action::make('solve')
            ->label('Selesai')
            ->icon(Heroicon::OutlinedCheck)
            ->color('success')
            ->authorize('update')
            ->visible(fn (): bool => ! $this->ticket()->trashed() && $this->ticket()->status !== TicketStatus::Done)
            ->modalHeading(fn (): string => "Selesaikan {$this->ticket()->code()}")
            ->modalSubmitActionLabel('Selesai')
            ->modalWidth('lg')
            ->schema([
                Textarea::make('resolution')
                    ->label('Penyelesaiannya')
                    ->placeholder('Contoh: Barang diganti baru, dikirim lewat kurir')
                    ->rows(3)
                    ->maxLength(5000),
                Toggle::make('tell')
                    ->label('Kabari pelanggan lewat WhatsApp')
                    ->visible(fn (): bool => (bool) $this->chat()?->isWindowOpen())
                    ->live(),
                Textarea::make('message')
                    ->label('Pesan ke pelanggan')
                    ->default(fn (): string => "Halo {$this->ticket()->contact->name}, permintaan Anda soal \"{$this->ticket()->subject}\" sudah selesai kami tangani. Kabari kami kalau masih ada kendala. Terima kasih.")
                    ->rows(4)
                    ->maxLength(Messenger::MAX_LENGTH)
                    ->required()
                    ->visible(fn (Get $get): bool => (bool) $get('tell')),
            ])
            ->action(function (array $data): void {
                $this->ticket()->resolve($data['resolution'] ?? null);
                $this->showChanges();

                if (! ($data['tell'] ?? false)) {
                    Notification::make()->success()->title('Tiket selesai')->send();

                    return;
                }

                try {
                    app(Messenger::class)->text($this->chat(includeResolved: true) ?? throw GraphError::windowClosed(), $data['message'], auth()->user());
                    Notification::make()->success()->title('Tiket selesai dan pelanggan sudah dikabari')->send();
                } catch (GraphError $error) {
                    Notification::make()->warning()->title('Tiket selesai, tapi pesannya belum terkirim')->body(e($error->getMessage()))->persistent()->send();
                }
            });
    }

    protected function afterSave(): void
    {
        $this->showChanges();
    }

    private function showChanges(): void
    {
        $this->refreshFormData(['due_at', 'resolution']);
        $this->dispatch(NotesRelationManager::REFRESH);
        $this->dispatch('refresh-sidebar');
    }

    private function ticket(): Ticket
    {
        /** @var Ticket */
        return $this->getRecord();
    }

    /** @param bool $includeResolved akses ke chat bisa berasal dari tiket ini, yang baru saja diselesaikan */
    private function chat(bool $includeResolved = false): ?Chat
    {
        $chat = Chat::latestFor($this->ticket()->contact);

        return $chat && ($includeResolved || Chat::visibleTo(auth()->user())->whereKey($chat->getKey())->exists()) ? $chat : null;
    }
}
