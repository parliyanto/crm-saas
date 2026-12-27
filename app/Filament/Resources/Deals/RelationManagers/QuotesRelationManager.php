<?php

namespace App\Filament\Resources\Deals\RelationManagers;

use App\Filament\Resources\Quotes\QuoteResource;
use App\Models\Quote;
use App\Support\Rupiah;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class QuotesRelationManager extends RelationManager
{
    protected static string $relationship = 'quotes';

    protected static ?string $title = 'Penawaran';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->visibleTo(auth()->user()))
            ->columns([
                TextColumn::make('number')->label('Nomor'),
                TextColumn::make('total')->label('Total')->formatStateUsing(fn (int $state): string => Rupiah::format($state)),
                QuoteResource::statusColumn(),
                TextColumn::make('issued_at')->label('Tanggal')->date('j M Y'),
            ])
            ->defaultSort('id', 'desc')
            ->recordUrl(fn (Quote $record): string => QuoteResource::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('Belum ada penawaran untuk deal ini');
    }
}
