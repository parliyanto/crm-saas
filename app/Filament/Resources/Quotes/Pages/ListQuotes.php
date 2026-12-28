<?php

namespace App\Filament\Resources\Quotes\Pages;

use App\Filament\Resources\Quotes\QuoteResource;
use App\Support\CurrentWorkspace;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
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
                ->modalDescription('Penawaran dari sales dengan diskon di atas batas ini harus disetujui manajer atau admin sebelum dikirim. Penawaran yang sudah terkirim tidak terpengaruh.')
                ->modalSubmitActionLabel('Simpan')
                ->modalWidth('md')
                ->fillForm(fn (): array => ['limit' => app(CurrentWorkspace::class)->get()->discount_limit])
                ->schema([
                    TextInput::make('limit')
                        ->label('Diskon terbesar tanpa persetujuan')
                        ->suffix('%')
                        ->numeric()
                        ->step(0.01)
                        ->minValue(0)
                        ->maxValue(100)
                        ->formatStateUsing(fn (?string $state): ?string => $state === null ? null : (string) (float) $state)
                        ->helperText('Kosongkan kalau sales bebas memberi diskon. Isi 0 kalau semua diskon harus disetujui.'),
                ])
                ->action(function (array $data): void {
                    app(CurrentWorkspace::class)->get()->forceFill(['discount_limit' => $data['limit'] ?? null])->save();
                    Notification::make()->success()->title('Batas diskon disimpan')->send();
                }),
            CreateAction::make(),
        ];
    }
}
