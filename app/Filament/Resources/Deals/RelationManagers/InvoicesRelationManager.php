<?php

namespace App\Filament\Resources\Deals\RelationManagers;

use App\Filament\Resources\Invoices\InvoiceResource;
use App\Models\Invoice;
use App\Support\Rupiah;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class InvoicesRelationManager extends RelationManager
{
    protected static string $relationship = 'invoices';

    protected static ?string $title = 'Tagihan';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->visibleTo(auth()->user()))
            ->columns([
                TextColumn::make('number')->label('Nomor'),
                TextColumn::make('total')->label('Total')->formatStateUsing(fn (int $state): string => Rupiah::format($state)),
                InvoiceResource::statusColumn(),
                TextColumn::make('due_date')->label('Jatuh tempo')->date('j M Y'),
            ])
            ->defaultSort('id', 'desc')
            ->recordUrl(fn (Invoice $record): string => InvoiceResource::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('Belum ada tagihan untuk deal ini');
    }
}
