<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Filament\Support\ImportPage;
use App\Support\Import\ProductImporter;
use App\Support\Rupiah;
use Filament\Forms\Components\Toggle;

class ImportProducts extends ImportPage
{
    protected static string $resource = ProductResource::class;

    protected static string $importer = ProductImporter::class;

    protected function options(): array
    {
        return [
            Toggle::make('update_existing')
                ->label('Perbarui harga produk yang sudah ada')
                ->helperText('Produk dengan nama yang sama memakai harga dan satuan dari file ini. Kalau dimatikan, produk itu dilewati.')
                ->columnSpanFull(),
        ];
    }

    protected function importer(array $columns): ProductImporter
    {
        return new ProductImporter($columns, updateExisting: (bool) ($this->data['update_existing'] ?? false));
    }

    protected function sample(array $entry): array
    {
        $sample = [
            'Nama' => $entry['data']['name'],
            'Harga satuan' => Rupiah::format($entry['data']['price']),
            'Satuan' => $entry['data']['unit'],
        ];

        return $this->data['update_existing'] ?? false
            ? [...$sample, 'Harga lama' => $entry['old_price'] === null ? null : Rupiah::format($entry['old_price'])]
            : $sample;
    }

    protected function updateVerb(): string
    {
        return 'diperbarui';
    }
}
