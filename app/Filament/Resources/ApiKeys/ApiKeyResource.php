<?php

namespace App\Filament\Resources\ApiKeys;

use App\Filament\Support\Fields;
use App\Models\ApiKey;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class ApiKeyResource extends Resource
{
    protected static ?string $model = ApiKey::class;

    protected static ?string $slug = 'api';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCodeBracket;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'API';

    protected static ?string $modelLabel = 'kunci API';

    protected static ?string $pluralModelLabel = 'kunci API';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('name')
                ->label('Dipakai untuk')
                ->placeholder('Contoh: Toko online')
                ->helperText('Buat satu kunci untuk tiap sistem, supaya bisa dimatikan satu per satu.')
                ->trim()
                ->required()
                ->maxLength(60),
            Radio::make('can_write')
                ->label('Hak')
                ->options([0 => 'Hanya membaca', 1 => 'Membaca dan mengisi'])
                ->descriptions([
                    0 => 'Mengambil semua kontak, deal, penawaran, dan tiket perusahaan.',
                    1 => 'Juga menambah dan mengubah data. Tidak bisa menghapus.',
                ])
                ->default(0)
                ->required(),
            Fields::owner()
                ->label('Penanggung jawab data baru')
                ->helperText('Dipakai kalau sistem itu tidak menyebutkan penanggung jawabnya.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Dipakai untuk')->searchable()->sortable(),
                TextColumn::make('token_hint')->label('Kunci')->formatStateUsing(fn (string $state): string => "crm_…{$state}"),
                TextColumn::make('can_write')
                    ->label('Hak')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Membaca dan mengisi' : 'Hanya membaca')
                    ->color(fn (bool $state): string => $state ? 'warning' : 'gray'),
                TextColumn::make('owner.name')->label('Penanggung jawab data baru')->placeholder('–'),
                TextColumn::make('last_used_at')->label('Terakhir dipakai')->since()->placeholder('Belum pernah'),
                TextColumn::make('creator.name')->label('Dibuat oleh')->placeholder('–')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('name')
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->label('Matikan')
                    ->modalHeading(fn (ApiKey $record): string => "Matikan kunci {$record->name}?")
                    ->modalDescription('Sistem yang memakainya langsung tidak bisa terhubung lagi. Data yang sudah masuk tetap ada.')
                    ->modalSubmitActionLabel('Matikan')
                    ->successNotificationTitle('Kunci dimatikan'),
            ])
            ->emptyStateIcon(Heroicon::OutlinedCodeBracket)
            ->emptyStateHeading('Belum ada kunci API')
            ->emptyStateDescription('Untuk menyambungkan website, toko online, atau aplikasi kasir ke CRM. Biasanya dikerjakan oleh programmer.');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['owner', 'creator']);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageApiKeys::route('/')];
    }
}
