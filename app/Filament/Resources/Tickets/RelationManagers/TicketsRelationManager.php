<?php

namespace App\Filament\Resources\Tickets\RelationManagers;

use App\Filament\Resources\Tickets\TicketResource;
use App\Models\Ticket;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Tiket milik satu kontak, dipasang di halaman kontak. */
class TicketsRelationManager extends RelationManager
{
    protected static string $relationship = 'tickets';

    protected static ?string $title = 'Tiket';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('owner')->orderByDesc('number'))
            ->columns([
                TextColumn::make('number')->label('No.')->formatStateUsing(fn (Ticket $record): string => $record->code()),
                TextColumn::make('subject')->label('Masalah')->wrap(),
                TextColumn::make('status')->label('Status')->badge(),
                TicketResource::dueColumn()->sortable(false),
                TextColumn::make('owner.name')->label('Penanggung jawab')->placeholder('–'),
            ])
            ->recordUrl(fn (Ticket $record): string => TicketResource::getUrl('edit', ['record' => $record]))
            ->headerActions([
                Action::make('create')
                    ->label('Buat tiket')
                    ->icon(Heroicon::OutlinedLifebuoy)
                    ->url(fn (): string => TicketResource::getUrl('create', ['contact' => $this->getOwnerRecord()->getKey()])),
            ])
            ->emptyStateHeading('Belum ada tiket')
            ->emptyStateDescription('Catat keluhan atau permintaan pelanggan ini supaya tidak terlupa.');
    }
}
