<?php

namespace App\Filament\Resources\CustomFields;

use App\Enums\CustomFieldEntity;
use App\Enums\CustomFieldType;
use App\Filament\Resources\CustomFields\Pages\ManageCustomFields;
use App\Models\CustomField;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class CustomFieldResource extends Resource
{
    protected static ?string $model = CustomField::class;

    protected static ?string $slug = 'kolom-tambahan';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'kolom tambahan';

    protected static ?string $pluralModelLabel = 'kolom tambahan';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('label')
                ->label('Nama kolom')
                ->placeholder('Contoh: Tanggal lahir')
                ->trim()
                ->required()
                ->maxLength(60)
                ->scopedUnique(modifyQueryUsing: fn (Builder $query, Get $get, ?CustomField $record): Builder => $query
                    ->where('entity', $record?->entity->value ?? self::value($get('entity'))))
                ->columnSpanFull(),
            Select::make('entity')
                ->label('Dipasang di')
                ->options(CustomFieldEntity::class)
                ->default(fn (ManageCustomFields $livewire): string => $livewire->activeTab ?? CustomFieldEntity::Contact->value)
                ->selectablePlaceholder(false)
                ->required()
                ->disabledOn('edit')
                ->rule(fn (?CustomField $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    if (! $record && CustomField::where('entity', self::value($value))->count() >= CustomField::MAX) {
                        $fail('Sudah mencapai batas '.CustomField::MAX.' kolom.');
                    }
                }),
            Select::make('type')
                ->label('Jenis isian')
                ->options(CustomFieldType::class)
                ->default(CustomFieldType::Text)
                ->selectablePlaceholder(false)
                ->required()
                ->live()
                // Isi yang sudah ada belum tentu cocok dengan jenis lain.
                ->disabledOn('edit')
                ->helperText(fn (string $operation): ?string => $operation === 'create' ? 'Tidak bisa diganti setelah disimpan.' : null),
            Repeater::make('options')
                ->label('Pilihan')
                ->visible(fn (Get $get): bool => self::value($get('type')) === CustomFieldType::Select->value)
                ->table([TableColumn::make('Nama pilihan')->hiddenHeaderLabel()])
                ->compact()
                ->schema([
                    Hidden::make('id'),
                    TextInput::make('label')->label('Nama pilihan')->placeholder('Nama pilihan')->trim()->required()->maxLength(60)->distinct(),
                ])
                ->defaultItems(2)
                ->minItems(1)
                ->maxItems(CustomField::MAX_OPTIONS)
                ->addActionLabel('Tambah pilihan')
                ->rule(fn (?CustomField $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    foreach (array_diff_key($record?->choices() ?? [], array_column($value ?? [], 'label', 'id')) as $id => $label) {
                        if ($count = $record->filled()->where("custom->{$record->key()}", $id)->count()) {
                            $fail("Pilihan \"{$label}\" masih dipakai {$count} data, jadi belum bisa dihapus.");
                        }
                    }
                })
                ->columnSpanFull(),
            Toggle::make('is_required')->label('Wajib diisi')->helperText('Berlaku saat data dibuat atau diubah lewat form.'),
            Toggle::make('is_active')->label('Tampilkan')->default(true)->visibleOn('edit')->helperText('Kalau dimatikan, isinya tetap tersimpan.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('label')->label('Nama kolom')->searchable(),
                TextColumn::make('type')->label('Jenis isian')->badge()->color('gray'),
                TextColumn::make('choices')
                    ->label('Pilihan')
                    ->state(fn (CustomField $record): ?string => $record->type === CustomFieldType::Select ? implode(', ', $record->choices()) : null)
                    ->limit(60)
                    ->placeholder('–'),
                IconColumn::make('is_required')->label('Wajib')->boolean()->falseColor('gray'),
                IconColumn::make('is_active')->label('Tampil')->boolean()->falseColor('gray'),
            ])
            ->defaultSort('position')
            ->reorderable('position')
            ->paginated(false)
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->modalDescription(function (CustomField $record): string {
                    $count = $record->filled()->count();

                    return $count === 0
                        ? 'Belum ada data yang mengisi kolom ini.'
                        : number_format($count, 0, ',', '.').' data sudah mengisi kolom ini. Isinya ikut terhapus dan tidak bisa dikembalikan. Kalau hanya ingin menyembunyikan, pilih Ubah lalu matikan "Tampilkan".';
                }),
            ])
            ->emptyStateHeading('Belum ada kolom tambahan')
            ->emptyStateDescription('Buat isian yang khas untuk usaha Anda, misalnya tanggal lahir, ukuran, atau jenis kebutuhan.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageCustomFields::route('/')];
    }

    /** Isi pilihan bisa berupa enum atau teksnya, tergantung asalnya. */
    private static function value(mixed $state): ?string
    {
        return $state instanceof BackedEnum ? $state->value : $state;
    }
}
