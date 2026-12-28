<?php

namespace App\Filament\Resources\Products;

use App\Filament\Support\Fields;
use App\Filament\Support\HistoryAction;
use App\Models\Product;
use App\Support\Rupiah;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static ?string $slug = 'produk';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static string|UnitEnum|null $navigationGroup = 'Penjualan';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'produk';

    protected static ?string $pluralModelLabel = 'produk';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')
                ->label('Nama')
                ->placeholder('Contoh: Kopi Arabika 1 kg')
                ->helperText('Nama ini yang tampil di penawaran.')
                ->trim()
                ->required()
                ->maxLength(255)
                ->scopedUnique(ignoreRecord: true)
                ->columnSpanFull(),
            Fields::rupiah('price')->label('Harga satuan')->default(null),
            TextInput::make('unit')->label('Satuan')->placeholder('unit, kg, jam')->maxLength(20),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nama')->searchable()->sortable()->wrap(),
                TextColumn::make('unit')->label('Satuan')->placeholder('–'),
                TextColumn::make('price')
                    ->label('Harga satuan')
                    ->formatStateUsing(fn (int $state): string => Rupiah::format($state))
                    ->alignEnd()
                    ->sortable(),
            ])
            ->defaultSort('name')
            ->recordActions([
                HistoryAction::make()->visible(fn (Product $record): bool => auth()->user()->can('update', $record)),
                EditAction::make(),
                DeleteAction::make()->modalDescription('Penawaran yang sudah memakai produk ini tidak berubah.'),
            ])
            ->emptyStateHeading('Belum ada produk')
            ->emptyStateDescription('Simpan nama, satuan, dan harga barang atau jasa sekali saja, satu per satu atau dari Excel, lalu pilih saat membuat penawaran.');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageProducts::route('/'),
            'import' => Pages\ImportProducts::route('/import'),
        ];
    }
}
