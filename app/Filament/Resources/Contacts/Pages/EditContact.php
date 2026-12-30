<?php

namespace App\Filament\Resources\Contacts\Pages;

use App\Filament\Pages\Chats;
use App\Filament\Resources\Contacts\ContactResource;
use App\Filament\Support\HistoryAction;
use App\Models\Chat;
use App\Models\Contact;
use App\Models\WhatsAppConnection;
use App\Support\Phone;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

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
            Action::make('mergeContact')
                ->label('Gabungkan')
                ->icon(Heroicon::OutlinedDocumentDuplicate)
                ->color('gray')
                ->visible(fn (): bool => ! $this->getRecord()->trashed() && auth()->user()->can('merge', Contact::class))
                ->modalHeading(fn (): string => "Gabungkan ke {$this->getRecord()->name}")
                ->modalDescription(FindDuplicateContacts::explanation())
                ->modalSubmitActionLabel('Gabungkan')
                ->modalWidth('lg')
                ->schema([
                    Select::make('duplicate')
                        ->label('Kontak dobelnya')
                        ->placeholder('Cari nama, telepon, atau email')
                        ->searchable()
                        ->getSearchResultsUsing(fn (string $search): array => $this->others()
                            ->where(fn (Builder $query) => $query->whereLike('name', "%{$search}%")->orWhereLike('email', "%{$search}%")
                                ->when(Phone::normalize($search), fn (Builder $query, string $phone) => $query->orWhereLike('phone', "%{$phone}%")))
                            ->orderBy('name')->limit(20)->get()
                            ->mapWithKeys(fn (Contact $contact): array => [$contact->id => "{$contact->name} · ".FindDuplicateContacts::summary($contact)])->all())
                        ->getOptionLabelUsing(fn (mixed $value): ?string => $this->others()->find((int) $value)?->name)
                        ->required(),
                ])
                ->action(function (array $data): void {
                    if (FindDuplicateContacts::merge($this->getRecord(), $this->others()->whereKey($data['duplicate'])->get())) {
                        $this->redirect(ContactResource::getUrl('edit', ['record' => $this->getRecord()]));
                    }
                }),
            HistoryAction::make(),
            DeleteAction::make(),
            RestoreAction::make(),
        ];
    }

    private function others(): Builder
    {
        return Contact::query()->visibleTo(auth()->user())->with(['company', 'owner'])->withCount(['deals', 'activities'])->whereKeyNot($this->getRecord()->getKey());
    }
}
