<?php

namespace App\Filament\Support;

use App\Models\Contact;
use App\Models\Deal;
use App\Models\Product;
use App\Support\CurrentWorkspace;
use App\Support\QuoteTotals;
use App\Support\Rupiah;
use Closure;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/** Bagian form yang sama untuk penawaran dan tagihan. */
class DocumentForm
{
    /** @return list<Select> */
    public static function parties(): array
    {
        return [
            Select::make('deal_id')
                ->label('Deal')
                ->relationship(
                    'deal',
                    'title',
                    fn (Builder $query, ?Model $record) => Fields::visibleOrSelected($record?->deal_id)($query),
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
                    fn (Builder $query, Get $get, ?Model $record) => Fields::visibleOrSelected(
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
        ];
    }

    public static function owner(): Select
    {
        return Fields::owner()->default(fn (): ?int => self::sourceDeal()?->owner_id ?? auth()->id());
    }

    /**
     * Pilihan katalog dan daftar barang.
     *
     * @param  bool  $tracksCatalog  menyimpan produk asalnya, untuk menilai potongan harga
     * @return array{Select, Repeater}
     */
    public static function items(bool $tracksCatalog): array
    {
        return [
            Select::make('catalog')
                ->label('Ambil dari katalog')
                ->placeholder('Pilih atau cari produk')
                ->visible(fn (): bool => Product::exists())
                ->options(fn (): array => self::catalog())
                ->getSearchResultsUsing(fn (string $search): array => self::catalog($search))
                ->searchable()
                ->noSearchResultsMessage('Tidak ada di katalog. Bisa diketik langsung lewat Tambah item.')
                ->dehydrated(false)
                ->live()
                ->afterStateUpdated(function (mixed $state, Get $get, Set $set) use ($tracksCatalog): void {
                    $set('catalog', null);

                    if (is_numeric($state) && ($product = Product::find((int) $state))) {
                        // Baris yang masih kosong atau masih isian awal dari deal diganti, supaya totalnya tidak dobel.
                        $items = collect($get('items'))->reject(self::isUntouched(...));
                        $line = $product->toQuoteItem();
                        $set('items', [...$items, (string) Str::uuid() => $tracksCatalog ? $line : Arr::except($line, ['product_id', 'list_price'])]);
                    }
                }),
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
                    ...($tracksCatalog ? [
                        Hidden::make('product_id')
                            ->dehydrateStateUsing(fn (mixed $state): ?int => is_numeric($state) ? Product::whereKey((int) $state)->value('id') : null),
                        // Hanya untuk tampilan. Yang tersimpan selalu diambil dari katalog oleh QuoteItem.
                        Hidden::make('list_price')->dehydrated(false),
                    ] : []),
                    Hidden::make('prefilled')->dehydrated(false),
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
                    Fields::rupiah('unit_price')
                        ->label('Harga satuan')
                        ->live(onBlur: true)
                        ->helperText(fn (Get $get): ?string => $tracksCatalog && self::priceCut($get('quantity'), $get('unit_price'), $get('list_price')) > 0
                            ? 'Katalog '.Rupiah::format((int) $get('list_price'))
                            : null),
                    TextEntry::make('line_total_preview')
                        ->hiddenLabel()
                        ->state(fn (Get $get): string => Rupiah::format(self::line($get('quantity'), $get('unit_price')))),
                ])
                ->default(function (): array {
                    $deal = self::sourceDeal();
                    $item = [
                        'description' => $deal?->title,
                        'quantity' => 1,
                        'unit' => null,
                        'unit_price' => $deal->value ?? 0,
                    ];

                    return [[...$item, 'prefilled' => self::fingerprint($item)]];
                })
                ->minItems(1)
                ->maxItems(100)
                ->addActionLabel('Tambah item'),
        ];
    }

    /** @return array{TextInput, TextInput, TextEntry} diskon, PPN, dan total */
    public static function totalsFields(): array
    {
        return [
            Fields::rupiah('discount')
                ->label('Diskon')
                ->live(onBlur: true)
                ->hint(function (Get $get): ?string {
                    $totals = self::totals($get);

                    return $totals->discount > 0 ? QuoteTotals::percentText(QuoteTotals::discountPercent($totals->subtotal, $totals->discount)) : null;
                })
                ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, callable $fail) use ($get): void {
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
        ];
    }

    public static function totals(Get $get): QuoteTotals
    {
        return QuoteTotals::from(
            collect($get('items'))->map(fn (array $item): int => self::line($item['quantity'] ?? 0, $item['unit_price'] ?? 0)),
            Rupiah::parse($get('discount')),
            is_numeric($get('tax_rate')) ? $get('tax_rate') : 0,
        );
    }

    public static function priceCut(mixed $quantity, mixed $unitPrice, mixed $listPrice): int
    {
        return QuoteTotals::priceCut(is_numeric($quantity) ? $quantity : 0, Rupiah::parse($unitPrice), is_numeric($listPrice) ? (int) $listPrice : null);
    }

    private static function line(mixed $quantity, mixed $unitPrice): int
    {
        return QuoteTotals::line(is_numeric($quantity) ? $quantity : 0, Rupiah::parse($unitPrice));
    }

    /** Deal asal saat halaman dibuka dari tombol di halaman deal. */
    private static function sourceDeal(): ?Deal
    {
        return self::visibleDeal(request()->query('deal'));
    }

    private static function visibleDeal(mixed $id): ?Deal
    {
        return is_numeric($id) ? Deal::query()->visibleTo(auth()->user())->find((int) $id) : null;
    }

    /** @return array<int, string> */
    private static function catalog(string $search = ''): array
    {
        return Product::query()->matching($search)->orderBy('name')->limit(50)->get()
            ->mapWithKeys(fn (Product $product): array => [$product->id => $product->label()])
            ->all();
    }

    /** Baris kosong, atau baris isian awal yang belum disentuh pengguna. */
    private static function isUntouched(array $item): bool
    {
        return (blank($item['description'] ?? null) && Rupiah::parse($item['unit_price'] ?? 0) === 0)
            || (filled($item['prefilled'] ?? null) && $item['prefilled'] === self::fingerprint($item));
    }

    /** @param array<string, mixed> $item */
    private static function fingerprint(array $item): string
    {
        return implode('|', [$item['description'] ?? '', (float) ($item['quantity'] ?? 0), $item['unit'] ?? '', Rupiah::parse($item['unit_price'] ?? 0)]);
    }
}
