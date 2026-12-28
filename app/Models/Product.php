<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\RecordsHistory;
use App\Support\Rupiah;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Barang atau jasa di katalog. Isi dan harganya disalin ke item penawaran, supaya
 * penawaran lama tidak ikut berubah saat harga berubah.
 */
class Product extends Model
{
    use BelongsToWorkspace, RecordsHistory;

    protected const HISTORY = ['name' => 'Nama', 'unit' => 'Satuan', 'price' => 'Harga satuan'];

    protected $fillable = ['name', 'unit', 'price'];

    protected function casts(): array
    {
        return ['price' => 'integer'];
    }

    public function historyName(): string
    {
        return $this->name;
    }

    /** Semua kata harus ada, urutannya bebas: "arabika 1kg" menemukan "Kopi 1kg Arabika". */
    #[Scope]
    protected function matching(Builder $query, string $search): void
    {
        foreach (preg_split('/\s+/u', trim($search), flags: PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $query->whereLike('name', "%{$word}%");
        }
    }

    /** Produk dengan nama yang sama persis; besar kecil huruf dan spasi berlebih diabaikan. */
    public static function named(string $name): ?self
    {
        return blank($name) ? null : self::query()->matching($name)->get()
            ->first(fn (self $product): bool => self::normalize($product->name) === self::normalize($name));
    }

    public function isMentionedIn(string $text): bool
    {
        return str_contains(self::normalize($text), self::normalize($this->name));
    }

    public static function normalize(string $text): string
    {
        return mb_strtolower(Str::squish($text));
    }

    public function label(): string
    {
        return "{$this->name} · ".Rupiah::format($this->price).($this->unit ? " / {$this->unit}" : '');
    }

    /** @return array{product_id: int, list_price: int, description: string, quantity: int, unit: ?string, unit_price: int} */
    public function toQuoteItem(): array
    {
        return [
            'product_id' => $this->id,
            'list_price' => $this->price,
            'description' => $this->name,
            'quantity' => 1,
            'unit' => $this->unit,
            'unit_price' => $this->price,
        ];
    }
}
