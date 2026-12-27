<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Support\Rupiah;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Barang atau jasa di katalog. Isinya disalin ke item penawaran, bukan ditautkan,
 * supaya penawaran lama tidak ikut berubah saat harga berubah.
 */
class Product extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['name', 'unit', 'price'];

    protected function casts(): array
    {
        return ['price' => 'integer'];
    }

    /** Semua kata harus ada, urutannya bebas: "arabika 1kg" menemukan "Kopi 1kg Arabika". */
    #[Scope]
    protected function matching(Builder $query, string $search): void
    {
        foreach (preg_split('/\s+/u', trim($search), flags: PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $query->whereLike('name', "%{$word}%");
        }
    }

    public function label(): string
    {
        return "{$this->name} · ".Rupiah::format($this->price).($this->unit ? " / {$this->unit}" : '');
    }

    /** @return array{description: string, quantity: int, unit: ?string, unit_price: int} */
    public function toQuoteItem(): array
    {
        return ['description' => $this->name, 'quantity' => 1, 'unit' => $this->unit, 'unit_price' => $this->price];
    }
}
