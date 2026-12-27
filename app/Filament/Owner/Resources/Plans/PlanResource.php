<?php

namespace App\Filament\Owner\Resources\Plans;

use App\Filament\Support\Fields;
use App\Models\Plan;
use App\Support\Rupiah;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PlanResource extends Resource
{
    protected static ?string $model = Plan::class;

    protected static ?string $slug = 'paket';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'paket';

    protected static ?string $pluralModelLabel = 'paket';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('Nama')->required()->maxLength(50)->unique(ignoreRecord: true),
            Fields::rupiah('price')->label('Harga per bulan')->helperText('Perubahan harga berlaku untuk pembayaran berikutnya.'),
            TextInput::make('max_users')
                ->label('Batas pengguna')
                ->numeric()
                ->integer()
                ->minValue(1)
                ->maxValue(100_000)
                ->placeholder('Tanpa batas')
                ->helperText('Termasuk admin. Kosongkan jika tanpa batas.'),
            Toggle::make('is_active')->label('Ditawarkan ke pelanggan')->default(true)->inline(false),
            TextInput::make('description')->label('Keterangan')->placeholder('Contoh: Untuk tim kecil')->maxLength(255)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nama')->description(fn (Plan $record): ?string => $record->description),
                TextColumn::make('price')->label('Harga per bulan')->formatStateUsing(fn (int $state): string => Rupiah::format($state))->alignEnd(),
                TextColumn::make('max_users')->label('Batas pengguna')->placeholder('Tanpa batas')->alignEnd(),
                TextColumn::make('workspaces_count')->label('Dipakai perusahaan')->counts('workspaces')->alignEnd(),
                IconColumn::make('is_active')->label('Ditawarkan')->boolean(),
            ])
            ->defaultSort('price')
            ->paginated(false)
            ->recordActions([
                EditAction::make(),
                // Hanya muncul untuk paket yang belum pernah dipakai; selebihnya cukup berhenti ditawarkan.
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManagePlans::route('/')];
    }
}
