<?php

namespace App\Support\Import;

use App\Models\Product;
use App\Support\Rupiah;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/** Impor katalog. Produk yang sama dikenali dari namanya, tanpa membedakan huruf besar dan kecil. */
class ProductImporter extends Importer
{
    public const FIELDS = ['name' => 'Nama', 'price' => 'Harga satuan', 'unit' => 'Satuan'];

    public const REQUIRED = ['name', 'price'];

    protected const ALIASES = [
        'name' => ['nama', 'nama produk', 'nama barang', 'nama item', 'nama jasa', 'nama layanan', 'produk', 'barang', 'item', 'jasa', 'layanan', 'product', 'product name', 'item name', 'name', 'nama barang jasa', 'uraian', 'deskripsi', 'description', 'keterangan'],
        'price' => ['harga jual', 'harga satuan', 'harga', 'harga rp', 'harga jual rp', 'harga satuan rp', 'selling price', 'unit price', 'price', 'tarif'],
        'unit' => ['satuan', 'unit', 'sat', 'uom', 'kemasan'],
    ];

    /** Kolom harga dengan kata ini tidak pernah ditebak, supaya harga modal tidak sampai ke pelanggan. */
    private const NOT_SELLING_PRICE = ['beli', 'modal', 'pokok', 'hpp', 'total', 'cost'];

    /** @param array<string, int|null> $columns kolom CRM => urutan kolom di file */
    public function __construct(protected readonly array $columns, private readonly bool $updateExisting = false) {}

    public static function guessColumns(array $headers): array
    {
        $guess = parent::guessColumns($headers);

        if ($guess['price'] === null) {
            // "Harga 2026" atau "Harga Retail" ditebak hanya bila tidak ada pilihan lain yang mirip.
            $similar = array_keys(array_filter(self::normalize($headers), function (string $header): bool {
                $words = explode(' ', $header);

                return array_intersect($words, ['harga', 'price']) && ! array_intersect($words, self::NOT_SELLING_PRICE);
            }));
            $guess['price'] = count($similar) === 1 ? $similar[0] : null;
        }

        return $guess;
    }

    public function analyze(Spreadsheet $sheet): array
    {
        $known = Product::orderBy('id')->get()->unique(fn (Product $product): string => self::key($product->name))
            ->keyBy(fn (Product $product): string => self::key($product->name));
        $inFile = [];
        $result = [];

        foreach ($sheet->rows as $number => $cells) {
            $data = [
                'name' => ($name = $this->value($cells, 'name')) === null ? null : Str::squish($name),
                'price' => ($price = $this->value($cells, 'price')) === null ? null : Rupiah::fromText($price),
                'unit' => ($unit = $this->value($cells, 'unit')) === null ? null : Str::squish($unit),
            ];
            $entry = ['row' => $number, 'status' => 'new', 'reason' => null, 'product_id' => null, 'old_price' => null, 'data' => $data];

            if ($error = $this->validate($data, $price)) {
                $result[] = [...$entry, 'status' => 'error', 'reason' => $error];

                continue;
            }

            $key = self::key($data['name']);

            if (isset($inFile[$key])) {
                [$twin, $twinPrice] = $inFile[$key];
                $result[] = [...$entry, 'status' => 'skip', 'reason' => $twinPrice === $data['price']
                    ? "Sama dengan baris {$twin}"
                    : "Namanya sama dengan baris {$twin}, tapi harganya berbeda"];

                continue;
            }

            $inFile[$key] = [$number, $data['price']];
            $result[] = [...$entry, ...$this->decideExisting($known->get($key), $data)];
        }

        return $result;
    }

    public function run(array $entries): void
    {
        DB::transaction(function () use ($entries): void {
            foreach ($entries as $entry) {
                match ($entry['status']) {
                    'new' => Product::create($entry['data']),
                    // Satuan yang kosong di file tidak menghapus satuan yang sudah tersimpan.
                    'update' => Product::findOrFail($entry['product_id'])->update(array_filter(
                        ['price' => $entry['data']['price'], 'unit' => $entry['data']['unit']],
                        fn (mixed $value): bool => $value !== null,
                    )),
                    default => null,
                };
            }
        });
    }

    /**
     * @param  array{name: ?string, price: ?int, unit: ?string}  $data
     * @return array<string, mixed>
     */
    private function decideExisting(?Product $product, array $data): array
    {
        return match (true) {
            $product === null => [],
            ! $this->updateExisting => ['status' => 'skip', 'reason' => 'Sudah ada di katalog'],
            $product->price === $data['price'] && in_array($data['unit'], [null, $product->unit], true) => ['status' => 'skip', 'reason' => 'Harga dan satuannya tidak berubah'],
            default => ['status' => 'update', 'product_id' => $product->id, 'old_price' => $product->price],
        };
    }

    /** @param array{name: ?string, price: ?int, unit: ?string} $data */
    private function validate(array $data, ?string $rawPrice): ?string
    {
        if ($data['name'] === null) {
            return 'Nama kosong';
        }

        if ($rawPrice === null) {
            return 'Harga kosong';
        }

        if ($data['price'] === null) {
            return "Harga tidak terbaca ({$rawPrice}). Tulis angkanya saja, contoh: 12500";
        }

        $validator = Validator::make($data, ['name' => 'max:255', 'unit' => 'nullable|max:20'], attributes: self::FIELDS);

        return $validator->fails() ? $validator->errors()->first() : null;
    }

    private static function key(string $name): string
    {
        return Str::lower(Str::squish($name));
    }
}
