<?php

namespace App\Filament\Resources\Deals\Pages;

use App\Filament\Pages\Pipeline;
use App\Filament\Resources\Deals\DealResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Quotes\QuoteResource;
use App\Filament\Support\HistoryAction;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditDeal extends EditRecord
{
    protected static string $resource = DealResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('createQuote')
                ->label('Buat penawaran')
                ->icon(Heroicon::OutlinedDocumentText)
                ->url(fn (): string => QuoteResource::getUrl('create', ['deal' => $this->getRecord()->getKey()]))
                ->hidden(fn (): bool => $this->getRecord()->trashed()),
            Action::make('createInvoice')
                ->label('Buat tagihan')
                ->icon(Heroicon::OutlinedBanknotes)
                ->color('gray')
                ->url(fn (): string => InvoiceResource::getUrl('create', ['deal' => $this->getRecord()->getKey()]))
                ->hidden(fn (): bool => $this->getRecord()->trashed()),
            HistoryAction::make(),
            DeleteAction::make(),
            RestoreAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return Pipeline::urlFor($this->getRecord());
    }
}
