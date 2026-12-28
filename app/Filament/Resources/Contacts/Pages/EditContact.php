<?php

namespace App\Filament\Resources\Contacts\Pages;

use App\Filament\Pages\Chats;
use App\Filament\Resources\Contacts\ContactResource;
use App\Filament\Support\HistoryAction;
use App\Models\Chat;
use App\Models\WhatsAppConnection;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditContact extends EditRecord
{
    protected static string $resource = ContactResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('chat')
                ->label('Chat WhatsApp')
                ->icon(Heroicon::OutlinedChatBubbleLeftRight)
                ->color('gray')
                ->visible(fn (): bool => ! $this->getRecord()->trashed() && WhatsAppConnection::current() !== null)
                ->action(function (): void {
                    $chat = Chat::for($this->getRecord());

                    if ($chat && Chat::visibleTo(auth()->user())->whereKey($chat->getKey())->exists()) {
                        $this->redirect(Chats::getUrl(['chat' => $chat->getKey()]));

                        return;
                    }

                    Notification::make()->warning()->title($chat
                        ? 'Nomor ini juga tercatat di kontak milik rekan Anda, dan chat-nya ada di sana.'
                        : 'Isi dan simpan nomor WhatsApp kontak ini dulu.')->send();
                }),
            HistoryAction::make(),
            DeleteAction::make(),
            RestoreAction::make(),
        ];
    }
}
