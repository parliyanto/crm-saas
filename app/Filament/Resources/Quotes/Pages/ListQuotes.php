<?php

namespace App\Filament\Resources\Quotes\Pages;

use App\Filament\Resources\Quotes\QuoteResource;
use App\Models\Product;
use App\Support\CurrentWorkspace;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;

class ListQuotes extends ListRecords
{
    protected static string $resource = QuoteResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('discountLimit')
                ->label('Batas diskon')
                ->icon(Heroicon::OutlinedReceiptPercent)
                ->color('gray')
                ->visible(fn (): bool => QuoteResource::isManager())
                ->modalDescription('Penawaran dari sales dengan diskon di atas batas ini harus disetujui manajer atau admin sebelum dikirim. Harga satuan yang diketik di bawah katalog ikut dihitung sebagai diskon. Penawaran yang sudah terkirim tidak terpengaruh.')
                ->modalSubmitActionLabel('Simpan')
                ->modalWidth('md')
                ->fillForm(fn (): array => [
                    'limit' => app(CurrentWorkspace::class)->get()->discount_limit,
                    'off_catalog' => app(CurrentWorkspace::class)->get()->approve_off_catalog,
                ])
                ->schema([
                    TextInput::make('limit')
                        ->label('Diskon terbesar tanpa persetujuan')
                        ->suffix('%')
                        ->numeric()
                        ->step(0.01)
                        ->minValue(0)
                        ->maxValue(100)
                        ->formatStateUsing(fn (?string $state): ?string => $state === null ? null : (string) (float) $state)
                        ->live(onBlur: true)
                        ->helperText('Kosongkan kalau sales bebas memberi diskon. Isi 0 kalau semua diskon harus disetujui.'),
                    Toggle::make('off_catalog')
                        ->label('Barang di luar katalog juga harus disetujui')
                        ->helperText('Tanpa ini, sales bisa mengetik barang dengan nama yang sedikit berbeda dari katalog dan memberi harga berapa pun.')
                        ->visible(fn (Get $get): bool => filled($get('limit')) && Product::exists()),
                ])
                ->action(function (array $data): void {
                    app(CurrentWorkspace::class)->get()->forceFill([
                        'discount_limit' => $data['limit'] ?? null,
                        'approve_off_catalog' => $data['off_catalog'] ?? false,
                    ])->save();
                    Notification::make()->success()->title('Batas diskon disimpan')->send();
                }),
            CreateAction::make(),
        ];
    }
}
