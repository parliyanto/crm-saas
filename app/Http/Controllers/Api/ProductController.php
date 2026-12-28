<?php

namespace App\Http\Controllers\Api;

use App\Models\Product;
use App\Support\Rupiah;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ProductController extends ApiController
{
    public const PATH = 'products';

    public const TITLE = 'Produk';

    public const NOTE = 'Katalog untuk penawaran. Mengganti harga tidak mengubah penawaran yang sudah dibuat.';

    public const EXAMPLE = [
        'id' => 7, 'name' => 'Kopi Arabika 1 kg', 'unit' => 'kg', 'price' => 185000, 'created_at' => '2026-12-28T10:00:00+07:00', 'updated_at' => '2026-12-28T10:00:00+07:00',
    ];

    public static function fields(): array
    {
        return [
            'name' => 'Nama. Wajib, dan tidak boleh sama dengan produk lain.',
            'price' => 'Harga dalam rupiah penuh. Wajib.',
            'unit' => 'Satuan, contoh: kg.',
        ];
    }

    public static function filters(): array
    {
        return [
            'name' => ['Nama, sama persis (huruf besar kecil tidak dibedakan)', ['string'], fn (Builder $query, string $value) => $query->whereRaw('lower(name) = ?', [Str::lower($value)])],
            'search' => ['Kata-kata di namanya, urutannya bebas', ['string', 'max:100'], fn (Builder $query, string $value) => $query->matching($value)],
        ];
    }

    protected function query(): Builder
    {
        return Product::query();
    }

    protected function required(): array
    {
        return ['name', 'price'];
    }

    protected function rules(?Model $record): array
    {
        return [
            'name' => ['string', 'max:255', function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                if (is_string($value) && ($id = Product::whereRaw('lower(name) = ?', [Str::lower($value)])->when($record, fn (Builder $query) => $query->whereKeyNot($record->getKey()))->value('id'))) {
                    $fail("Nama ini sudah dipakai produk dengan id {$id}.");
                }
            }],
            'price' => ['integer', 'min:0', 'max:'.Rupiah::MAX],
            'unit' => ['nullable', 'string', 'max:20'],
        ];
    }

    /** @param Product $record */
    protected function present(Model $record): array
    {
        return [
            'id' => $record->id,
            'name' => $record->name,
            'unit' => $record->unit,
            'price' => $record->price,
            'created_at' => self::time($record->created_at),
            'updated_at' => self::time($record->updated_at),
        ];
    }
}
