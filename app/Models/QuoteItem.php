<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Support\ChangeLog;
use App\Support\QuoteTotals;
use App\Support\Rupiah;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuoteItem extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['product_id', 'description', 'quantity', 'unit', 'unit_price', 'position'];

    protected $attributes = ['product_id' => null, 'list_price' => null, 'off_catalog' => true];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:2', 'unit_price' => 'integer', 'line_total' => 'integer', 'list_price' => 'integer', 'off_catalog' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $item): void {
            if (! $item->exists || $item->isDirty(['product_id', 'description'])) {
                $item->linkToCatalog();
            }

            $item->line_total = QuoteTotals::line($item->quantity, $item->unit_price);
        });
        static::saved(fn (self $item) => Quote::recalculate($item->quote_id));
        static::deleted(fn (self $item) => Quote::recalculate($item->quote_id));

        static::created(fn (self $item) => $item->recordHistory(null, $item->describe()));
        static::updated(fn (self $item) => $item->recordHistory((new self)->setRawAttributes($item->getRawOriginal())->describe(), $item->describe()));
        static::deleted(fn (self $item) => $item->recordHistory($item->describe(), null));
    }

    protected function workspaceReferences(): array
    {
        return ['quote_id' => 'quotes', 'product_id' => 'products'];
    }

    /**
     * Mencatat harga katalog barang ini, yang dipakai menilai potongan harga. Nama yang sama persis dengan
     * katalog menang atas pilihan pengguna, jadi memilih barang murah lalu mengganti namanya tidak berguna.
     */
    private function linkToCatalog(): void
    {
        $product = Product::named($this->description)
            ?? ($this->product_id ? Product::find($this->product_id) : null);

        if (! $product) {
            // Produknya bisa saja sudah dihapus dari katalog; harga yang sudah tercatat tetap berlaku.
            if (! $this->exists || $this->isDirty('product_id')) {
                $this->list_price = null;
            }

            $this->product_id = null;
            $this->off_catalog = $this->list_price === null || $this->isDirty('description');

            return;
        }

        $this->product_id = $product->id;
        $this->off_catalog = ! $product->isMentionedIn($this->description);

        if ($this->list_price === null || $this->isDirty('product_id')) {
            $this->list_price = $product->price;
        }
    }

    private function recordHistory(?string $from, ?string $to): void
    {
        ChangeLog::part(Quote::class, $this->quote_id, "item_{$this->id}", 'Barang', $from, $to);
    }

    /** Contoh: "Kopi, 10 kg × Rp 100.000". */
    private function describe(): string
    {
        $quantity = rtrim(rtrim(number_format((float) $this->quantity, 2, ',', '.'), '0'), ',');

        return "{$this->description}, {$quantity} ".($this->unit ? "{$this->unit} " : '').'× '.Rupiah::format($this->unit_price);
    }

    public function priceCut(): int
    {
        return QuoteTotals::priceCut($this->quantity, $this->unit_price, $this->list_price);
    }

    /** Isi yang menentukan harganya; berubah sedikit saja berarti perlu dilihat manajer lagi. */
    public function signature(): string
    {
        return implode('|', [Product::normalize($this->description), $this->quantity, Product::normalize((string) $this->unit), $this->unit_price]);
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }
}
