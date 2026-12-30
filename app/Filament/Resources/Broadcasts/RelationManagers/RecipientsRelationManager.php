<?php

namespace App\Filament\Resources\Broadcasts\RelationManagers;

use App\Enums\RecipientStatus;
use App\Filament\Pages\Chats;
use App\Filament\Resources\Contacts\ContactResource;
use App\Models\BroadcastRecipient;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class RecipientsRelationManager extends RelationManager
{
    protected static string $relationship = 'recipients';

    protected static ?string $title = 'Penerima';

    protected static bool $isLazy = false;

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['contact', 'message']))
            ->columns([
                TextColumn::make('contact.name')->label('Kontak')->description(fn (BroadcastRecipient $record): string => $record->phone)->searchable()->placeholder('Sudah dihapus'),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('sent_at')->label('Dikirim')->dateTime('j M H.i')->placeholder('–'),
                TextColumn::make('replied_at')->label('Membalas')->dateTime('j M H.i')->placeholder('–'),
                TextColumn::make('error')->label('Keterangan')->wrap()->placeholder('–'),
            ])
            ->defaultSort('id')
            ->filters([
                SelectFilter::make('status')->label('Status')->options(RecipientStatus::class)->multiple(),
                Filter::make('replied')->label('Yang membalas')->toggle()->query(fn (Builder $query) => $query->whereNotNull('replied_at')),
            ])
            ->recordUrl(fn (BroadcastRecipient $record): ?string => match (true) {
                $record->message !== null => Chats::getUrl(['chat' => $record->message->chat_id]),
                $record->contact !== null => ContactResource::getUrl('edit', ['record' => $record->contact]),
                default => null,
            })
            ->poll(fn (): ?string => $this->getOwnerRecord()->isOpen() ? '10s' : null)
            ->emptyStateHeading('Tidak ada yang cocok');
    }
}
