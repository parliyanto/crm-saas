<?php

namespace App\Filament\Resources\Contacts\Pages;

use App\Filament\Resources\Contacts\ContactResource;
use App\Models\Contact;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListContacts extends ListRecords
{
    protected static string $resource = ContactResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('duplicates')
                ->label('Kontak dobel')
                ->icon(Heroicon::OutlinedDocumentDuplicate)
                ->color('gray')
                ->visible(fn (): bool => auth()->user()->can('merge', Contact::class))
                ->url(ContactResource::getUrl('duplicates')),
            Action::make('import')
                ->label('Impor dari Excel')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->color('gray')
                ->url(ContactResource::getUrl('import')),
            CreateAction::make(),
        ];
    }
}
