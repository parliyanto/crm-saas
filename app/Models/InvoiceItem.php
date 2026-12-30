<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Support\ChangeLog;
use App\Support\QuoteTotals;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceItem extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['description', 'quantity', 'unit', 'unit_price', 'position'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:2', 'unit_price' => 'integer', 'line_total' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $item): void {
            $item->line_total = QuoteTotals::line($item->quantity, $item->unit_price);
        });
        static::saved(fn (self $item) => Invoice::recalculate($item->invoice_id));
        static::deleted(fn (self $item) => Invoice::recalculate($item->invoice_id));

        static::created(fn (self $item) => $item->recordHistory(null, $item->describe()));
        static::updated(fn (self $item) => $item->recordHistory((new self)->setRawAttributes($item->getRawOriginal())->describe(), $item->describe()));
        static::deleted(fn (self $item) => $item->recordHistory($item->describe(), null));
    }

    protected function workspaceReferences(): array
    {
        return ['invoice_id' => 'invoices'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    private function recordHistory(?string $from, ?string $to): void
    {
        ChangeLog::part(Invoice::class, $this->invoice_id, "item_{$this->id}", 'Barang', $from, $to);
    }

    private function describe(): string
    {
        return QuoteTotals::lineText($this->description, $this->quantity, $this->unit, $this->unit_price);
    }
}
