<?php

namespace App\Filament\Resources\Contacts\Pages;

use App\Enums\CustomFieldEntity;
use App\Filament\Resources\Contacts\ContactResource;
use App\Filament\Support\Fields;
use App\Filament\Support\ImportPage;
use App\Models\CustomField;
use App\Support\Import\ContactImporter;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;

class ImportContacts extends ImportPage
{
    protected static string $resource = ContactResource::class;

    protected static string $importer = ContactImporter::class;

    protected function options(): array
    {
        return [
            Fields::owner(),
            TextInput::make('tag')
                ->label('Tag untuk semua kontak ini')
                ->placeholder('Contoh: Impor Januari')
                ->helperText('Memudahkan mencari lagi kontak dari file ini.')
                ->maxLength(50),
            Toggle::make('fill_empty')
                ->label('Lengkapi kontak yang sudah ada')
                ->helperText('Hanya mengisi kolom yang masih kosong. Kalau dimatikan, kontak yang sudah ada dilewati.')
                ->columnSpanFull(),
        ];
    }

    protected function importer(array $columns): ContactImporter
    {
        $user = auth()->user();

        return new ContactImporter(
            columns: $columns,
            user: $user,
            // Sales selalu menjadi pemilik kontak yang diimpornya, apa pun yang dikirim browser.
            ownerId: $user->currentRole()?->managesAllRecords() ? (int) $this->data['owner_id'] : null,
            fillEmpty: (bool) ($this->data['fill_empty'] ?? false),
            extraTag: $this->data['tag'] ?? null,
        );
    }

    protected function sample(array $entry): array
    {
        return [
            'Nama' => $entry['data']['name'],
            'Telepon' => $entry['data']['phone'],
            'Email' => $entry['data']['email'],
            'Perusahaan' => $entry['data']['company'],
            'Tag' => implode(', ', $entry['data']['tags']),
        ] + CustomField::for(CustomFieldEntity::Contact)
            ->filter(fn (CustomField $field): bool => array_key_exists($field->key(), $entry['data']['custom']))
            ->mapWithKeys(fn (CustomField $field): array => [$field->label => $field->display($entry['data']['custom'][$field->key()])])
            ->all();
    }

    protected function updateVerb(): string
    {
        return 'dilengkapi';
    }
}
