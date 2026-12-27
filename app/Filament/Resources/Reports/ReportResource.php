<?php

namespace App\Filament\Resources\Reports;

use App\Enums\ReportFieldType;
use App\Enums\ReportRange;
use App\Enums\ReportSource;
use App\Models\Report;
use App\Support\Reports\ReportField;
use App\Support\Reports\ReportFields;
use App\Support\Reports\ReportPresets;
use App\Support\Reports\ReportResult;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use UnitEnum;

class ReportResource extends Resource
{
    private const MAX_FILTERS = 10;

    protected static ?string $model = Report::class;

    protected static ?string $slug = 'laporan';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Penjualan';

    protected static ?int $navigationSort = 5;

    protected static ?string $modelLabel = 'laporan';

    protected static ?string $pluralModelLabel = 'laporan';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Laporan')->columns(2)->components([
                TextInput::make('name')->label('Nama laporan')->placeholder('Contoh: Omzet per bulan')->trim()->required()->maxLength(100),
                Toggle::make('is_shared')
                    ->label('Bagikan ke tim')
                    ->helperText('Tiap orang tetap hanya melihat angka dari data yang boleh dibukanya.')
                    ->inline(false)
                    ->visible(fn (): bool => (bool) auth()->user()->currentRole()?->managesAllRecords()),
            ]),
            Section::make('Yang dihitung')->statePath('config')->columns(2)->components([
                Select::make('source')
                    ->label('Data')
                    ->options(self::labels(ReportSource::cases()))
                    ->default(ReportPresets::EMPTY['source'])
                    ->selectablePlaceholder(false)
                    ->required()
                    ->live()
                    // Kolom tiap data berbeda, jadi susunan lamanya tidak berlaku lagi.
                    ->afterStateUpdated(function (Set $set): void {
                        foreach (['measure', 'group', 'date_field', 'filters', 'columns'] as $key) {
                            $set($key, ReportPresets::EMPTY[$key]);
                        }
                    }),
                Select::make('measure')
                    ->label('Angkanya')
                    ->options(fn (Get $get): array => self::measures($get('source')))
                    ->default(ReportPresets::EMPTY['measure'])
                    ->selectablePlaceholder(false)
                    ->required(),
                Select::make('group')
                    ->label('Kelompokkan menurut')
                    ->options(fn (Get $get): array => self::fields($get('source'))->filter->isGroupable()
                        ->map(fn (ReportField $field): string => $field->label.($field->type->isDate() ? ' (per bulan)' : ''))->all())
                    ->placeholder('Tanpa pengelompokan'),
                Toggle::make('chart')->label('Tampilkan grafik')->default(true)->inline(false),
                Select::make('range')
                    ->label('Rentang waktu')
                    ->options(self::labels(ReportRange::cases()))
                    ->default(ReportPresets::EMPTY['range'])
                    ->selectablePlaceholder(false)
                    ->required()
                    ->live(),
                Select::make('date_field')
                    ->label('Menurut tanggal')
                    ->options(fn (Get $get): array => self::fields($get('source'))->filter(fn (ReportField $field): bool => $field->type->isDate())->map->label->all())
                    ->default(ReportPresets::EMPTY['date_field'])
                    ->selectablePlaceholder(false)
                    ->required(),
                DatePicker::make('from')->label('Dari tanggal')->minDate('1900-01-01')->maxDate('2200-12-31')->required()->visible(fn (Get $get): bool => $get('range') === ReportRange::Custom->value),
                DatePicker::make('until')->label('Sampai tanggal')->afterOrEqual('from')->maxDate('2200-12-31')->required()->visible(fn (Get $get): bool => $get('range') === ReportRange::Custom->value),
                Repeater::make('filters')
                    ->label('Saringan')
                    ->helperText('Hanya data yang memenuhi semua saringan yang dihitung.')
                    ->columns(3)
                    ->defaultItems(0)
                    ->maxItems(self::MAX_FILTERS)
                    ->reorderable(false)
                    ->addActionLabel('Tambah saringan')
                    ->schema([
                        Select::make('field')
                            ->label('Kolom')
                            ->options(fn (Get $get): array => self::fields($get('../../source'))->filter->isFilterable()->map->label->all())
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (Set $set): void {
                                foreach (['values' => [], 'text' => null, 'min' => null, 'max' => null] as $key => $value) {
                                    $set($key, $value);
                                }
                            }),
                        Select::make('values')
                            ->label('Salah satu dari')
                            ->multiple()
                            ->options(function (Get $get): array {
                                $field = self::filterField($get);

                                return $field?->options === null ? [] : $field->options + [ReportResult::NONE => $field->empty];
                            })
                            ->required()
                            ->columnSpan(2)
                            ->visible(fn (Get $get): bool => self::filterField($get)?->type === ReportFieldType::Option),
                        TextInput::make('text')
                            ->label('Mengandung kata')
                            ->required()
                            ->maxLength(100)
                            ->columnSpan(2)
                            ->visible(fn (Get $get): bool => self::filterField($get)?->type === ReportFieldType::Text),
                        TextInput::make('min')->label('Paling kecil')->numeric()->requiredWithout('max')->visible(fn (Get $get): bool => (bool) self::filterField($get)?->type->isNumeric()),
                        TextInput::make('max')->label('Paling besar')->numeric()->visible(fn (Get $get): bool => (bool) self::filterField($get)?->type->isNumeric()),
                    ])
                    ->columnSpanFull(),
                Select::make('columns')
                    ->label('Kolom di daftar data')
                    ->multiple()
                    ->options(fn (Get $get): array => self::fields($get('source'))->whereNull('filter')->map->label->all())
                    ->placeholder('Kolom bawaan')
                    ->maxItems(15)
                    ->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nama')->searchable()->sortable()->wrap(),
                TextColumn::make('data')->label('Data')->state(fn (Report $record): string => $record->source()->getLabel()),
                TextColumn::make('range')->label('Rentang waktu')->state(fn (Report $record): string => $record->range()->getLabel()),
                TextColumn::make('user.name')->label('Dibuat oleh'),
                IconColumn::make('is_shared')->label('Dibagikan')->boolean()->falseColor('gray'),
            ])
            ->defaultSort('name')
            ->recordUrl(fn (Report $record): string => self::getUrl('view', ['record' => $record]))
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->emptyStateIcon(Heroicon::OutlinedChartBar)
            ->emptyStateHeading('Belum ada laporan')
            ->emptyStateDescription('Susun laporan sendiri, atau mulai dari contoh lalu sesuaikan.')
            ->emptyStateActions([self::presetActions()]);
    }

    public static function presetActions(): ActionGroup
    {
        return ActionGroup::make(collect(ReportPresets::names())
            ->map(fn (string $name, string $key): Action => Action::make("preset-{$key}")->label($name)->url(self::getUrl('create', ['contoh' => $key])))
            ->values()->all())
            ->label('Mulai dari contoh')
            ->icon(Heroicon::OutlinedSparkles)
            ->color('gray')
            ->button();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('user')->visibleTo(auth()->user());
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListReports::route('/'),
            'create' => Pages\CreateReport::route('/create'),
            'view' => Pages\ViewReport::route('/{record}'),
            'edit' => Pages\EditReport::route('/{record}/edit'),
        ];
    }

    /** @return Collection<string, ReportField> */
    private static function fields(?string $source): Collection
    {
        return ReportFields::for(ReportSource::tryFrom((string) $source) ?? ReportSource::Deal);
    }

    private static function filterField(Get $get): ?ReportField
    {
        return filled($get('field')) ? self::fields($get('../../source'))->get($get('field')) : null;
    }

    /** @return array<string, string> */
    private static function measures(?string $source): array
    {
        return self::fields($source)->filter(fn (ReportField $field): bool => $field->type->isNumeric())
            ->flatMap(fn (ReportField $field): array => [
                "sum:{$field->key}" => 'Total '.mb_strtolower($field->label),
                "avg:{$field->key}" => 'Rata-rata '.mb_strtolower($field->label),
            ])
            ->prepend('Jumlah data', 'count')
            ->all();
    }

    /**
     * @param  list<ReportSource|ReportRange>  $cases
     * @return array<string, string>
     */
    private static function labels(array $cases): array
    {
        return collect($cases)->mapWithKeys(fn (ReportSource|ReportRange $case): array => [$case->value => $case->getLabel()])->all();
    }
}
