<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Support\QuoteTotals;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuoteItem extends Model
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
        static::saved(fn (self $item) => Quote::recalculate($item->quote_id));
        static::deleted(fn (self $item) => Quote::recalculate($item->quote_id));
    }

    protected function workspaceReferences(): array
    {
        return ['quote_id' => 'quotes'];
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }
}
