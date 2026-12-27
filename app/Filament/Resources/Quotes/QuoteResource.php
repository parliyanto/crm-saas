<?php

namespace App\Filament\Resources\Quotes;

use App\Enums\QuoteStatus;
use App\Filament\Support\Fields;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Quote;
use App\Support\CurrentWorkspace;
use App\Support\QuoteDocument;
use App\Support\QuoteTotals;
use App\Support\Rupiah;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class QuoteResource extends Resource
{
    protected static ?string $model = Quote::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = 'Penjualan';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'penawaran';

    protected static ?string $pluralModelLabel = 'penawaran';

    protected static ?string $recordTitleAttribute = 'number';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Pelanggan')->columns(2)->columnSpanFull()->components([
                Select::make('deal_id')
                    ->label('Deal')
                    ->relationship(
                        'deal',
                        'title',
                        fn (Builder $query, ?Quote $record) => Fields::visibleOrSelected($record?->deal_id)($query),
                    )
                    ->default(fn (): ?int => self::sourceDeal()?->id)
                    ->searchable()
                    ->preload()
                    ->live()
                    ->afterStateUpdated(function (?string $state, Set $set): void {
                        if ($deal = self::visibleDeal($state)) {
                            $set('contact_id', $deal->contact_id);
                            $set('company_id', $deal->company_id);
                        }
                    })
                    ->columnSpanFull(),
                Select::make('contact_id')
                    ->label('Kontak')
                    ->relationship(
                        'contact',
                        'name',
                        fn (Builder $query, Get $get, ?Quote $record) => Fields::visibleOrSelected(
                            $record?->contact_id,
                            self::visibleDeal($get('deal_id'))?->contact_id,
                        )($query),
                    )
                    ->default(fn (): ?int => self::sourceDeal()?->contact_id)
                    ->searchable(['name', 'phone', 'email'])
                    ->preload()
                    ->live()
                    ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                        if ($state && blank($get('company_id'))) {
                            $set('company_id', Contact::find($state)?->company_id);
                        }
                    })
                    ->required(),
                Select::make('company_id')
                    ->label('Perusahaan')
                    ->relationship('company', 'name')
                    ->default(fn (): ?int => self::sourceDeal()?->company_id)
                    ->searchable()
                    ->preload(),
                DatePicker::make('issued_at')
                    ->label('Tanggal')
                    ->default(fn (): string => today(config('crm.timezone'))->toDateString())
                    ->required(),
                DatePicker::make('valid_until')
                    ->label('Berlaku sampai')
                    ->default(fn (): string => today(config('crm.timezone'))->addDays(Quote::VALID_DAYS)->toDateString())
                    ->afterOrEqual('issued_at')
                    ->required(),
                Fields::owner()->default(fn (): ?int => self::sourceDeal()?->owner_id ?? auth()->id()),
            ]),
            Section::make('Item')->columnSpanFull()->components([
                Repeater::make('items')
                    ->hiddenLabel()
                    ->relationship()
                    ->orderColumn('position')
                    ->table([
                        TableColumn::make('Keterangan')->markAsRequired(),
                        TableColumn::make('Jumlah')->markAsRequired()->width('7rem'),
                        TableColumn::make('Satuan')->width('7rem'),
                        TableColumn::make('Harga satuan')->markAsRequired()->width('13rem'),
                        TableColumn::make('Total')->width('9rem'),
                    ])
                    ->schema([
                        TextInput::make('description')->label('Keterangan')->required()->maxLength(500),
                        TextInput::make('quantity')
                            ->label('Jumlah')
                            ->numeric()
                            ->step(0.01)
                            ->minValue(0.01)
                            ->maxValue(99_999)
                            ->default(1)
                            ->required()
                            ->live(onBlur: true),
                        TextInput::make('unit')->label('Satuan')->maxLength(20)->placeholder('unit'),
                        Fields::rupiah('unit_price')->label('Harga satuan')->live(onBlur: true),
                        TextEntry::make('line_total_preview')
                            ->hiddenLabel()
                            ->state(fn (Get $get): string => Rupiah::format(self::line($get('quantity'), $get('unit_price')))),
                    ])
                    ->default(function (): array {
                        $deal = self::sourceDeal();

                        return [[
                            'description' => $deal?->title,
                            'quantity' => 1,
                            'unit' => null,
                            'unit_price' => $deal->value ?? 0,
                        ]];
                    })
                    ->minItems(1)
                    ->maxItems(100)
                    ->addActionLabel('Tambah item'),
            ]),
            Section::make('Ringkasan')->columns(3)->columnSpanFull()->components([
                Fields::rupiah('discount')
                    ->label('Diskon')
                    ->live(onBlur: true)
                    ->rule(fn (Get $get) => function (string $attribute, mixed $value, callable $fail) use ($get): void {
                        if (Rupiah::parse($value) > self::totals($get)->subtotal) {
                            $fail('Diskon tidak boleh melebihi subtotal.');
                        }
                    }),
                TextInput::make('tax_rate')
                    ->label('PPN')
                    ->suffix('%')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(100)
                    ->default(fn () => app(CurrentWorkspace::class)->get()?->quote_tax_rate)
                    ->required()
                    ->live(onBlur: true),
                TextEntry::make('total_preview')
                    ->label('Total')
                    ->weight('bold')
                    ->size('lg')
                    ->state(fn (Get $get): string => Rupiah::format(self::totals($get)->total)),
                Textarea::make('notes')->label('Catatan untuk pelanggan')->rows(3)->maxLength(2000)->columnSpanFull(),
                Textarea::make('terms')
                    ->label('Syarat dan ketentuan')
                    ->default(fn () => app(CurrentWorkspace::class)->get()?->quote_terms)
                    ->helperText('Isi awalnya bisa diatur di Profil perusahaan.')
                    ->rows(4)
                    ->maxLength(5000)
                    ->columnSpanFull(),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columnSpanFull()->components([
                View::make('quotes.frame')->viewData(fn (Quote $record): array => [
                    'document' => QuoteDocument::html($record),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('number')->label('Nomor')->searchable()->sortable(),
                TextColumn::make('contact.name')
                    ->label('Kontak')
                    ->description(fn (Quote $record): ?string => $record->company?->name)
                    ->searchable()
                    ->placeholder('–'),
                TextColumn::make('total')
                    ->label('Total')
                    ->formatStateUsing(fn (int $state): string => Rupiah::format($state))
                    ->alignEnd()
                    ->sortable(),
                self::statusColumn(),
                TextColumn::make('valid_until')->label('Berlaku sampai')->date('j M Y')->sortable(),
                TextColumn::make('owner.name')->label('Penanggung jawab')->toggleable()->placeholder('–'),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('status')->label('Status')->options(QuoteStatus::class),
                SelectFilter::make('owner_id')
                    ->label('Penanggung jawab')
                    ->options(fn (): array => Fields::members())
                    ->visible(fn (): bool => (bool) auth()->user()->currentRole()?->managesAllRecords()),
                TrashedFilter::make()->visible(fn (): bool => auth()->user()->can('restoreAny', Quote::class)),
            ])
            ->recordActions([
                ViewAction::make()->label('Buka'),
                EditAction::make(),
                RestoreAction::make(),
            ])
            ->emptyStateHeading('Belum ada penawaran')
            ->emptyStateDescription('Buat dari sini, atau dari halaman deal supaya datanya terisi otomatis.');
    }

    public static function statusColumn(): TextColumn
    {
        return TextColumn::make('status')
            ->label('Status')
            ->badge()
            ->formatStateUsing(fn (Quote $record): string => $record->isExpired() ? 'Kedaluwarsa' : $record->status->getLabel())
            ->color(fn (Quote $record): string => $record->isExpired() ? 'warning' : $record->status->getColor());
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['contact', 'company', 'owner'])
            ->visibleTo(auth()->user());
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return self::getEloquentQuery()->withoutGlobalScope(SoftDeletingScope::class);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListQuotes::route('/'),
            'create' => Pages\CreateQuote::route('/create'),
            'view' => Pages\ViewQuote::route('/{record}'),
            'edit' => Pages\EditQuote::route('/{record}/edit'),
        ];
    }

    /** Deal asal saat halaman dibuka dari tombol "Buat penawaran". */
    private static function sourceDeal(): ?Deal
    {
        return self::visibleDeal(request()->query('deal'));
    }

    private static function visibleDeal(mixed $id): ?Deal
    {
        return is_numeric($id) ? Deal::query()->visibleTo(auth()->user())->find((int) $id) : null;
    }

    private static function line(mixed $quantity, mixed $unitPrice): int
    {
        return QuoteTotals::line(is_numeric($quantity) ? $quantity : 0, Rupiah::parse($unitPrice));
    }

    private static function totals(Get $get): QuoteTotals
    {
        return QuoteTotals::from(
            collect($get('items'))->map(fn (array $item): int => self::line($item['quantity'] ?? 0, $item['unit_price'] ?? 0)),
            Rupiah::parse($get('discount')),
            is_numeric($get('tax_rate')) ? $get('tax_rate') : 0,
        );
    }
}
