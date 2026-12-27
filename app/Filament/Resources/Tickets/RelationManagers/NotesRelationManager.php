<?php

namespace App\Filament\Resources\Tickets\RelationManagers;

use App\Models\TicketNote;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\On;

/** Catatan tim dan riwayat perubahan sebuah tiket. Tidak bisa diubah, supaya urutan kejadiannya bisa dipercaya. */
class NotesRelationManager extends RelationManager
{
    public const REFRESH = 'ticket-changed';

    protected static string $relationship = 'notes';

    protected static ?string $title = 'Catatan dan riwayat';

    protected static ?string $modelLabel = 'catatan';

    #[On(self::REFRESH)]
    public function refreshNotes(): void {}

    public function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Textarea::make('body')->label('Catatan')->placeholder('Hanya dilihat tim, tidak terkirim ke pelanggan.')->rows(4)->required()->maxLength(5000),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user')->orderByDesc('id'))
            ->columns([
                TextColumn::make('created_at')->label('Waktu')->dateTime('j M Y H.i'),
                TextColumn::make('body')
                    ->label('Catatan')
                    ->formatStateUsing(fn (string $state) => str(e($state))->replace("\n", '<br>')->toHtmlString())
                    ->color(fn (TicketNote $record): ?string => $record->is_event ? 'gray' : null)
                    ->wrap(),
                TextColumn::make('user.name')->label('Oleh')->placeholder('Otomatis'),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Tambah catatan')
                    ->modalHeading('Tambah catatan')
                    ->createAnother(false)
                    ->mutateDataUsing(fn (array $data): array => [...$data, 'user_id' => auth()->id()]),
            ])
            ->emptyStateHeading('Belum ada catatan');
    }
}
