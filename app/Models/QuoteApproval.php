<?php

namespace App\Models;

use App\Enums\ApprovalStatus;
use App\Models\Concerns\BelongsToWorkspace;
use App\Support\QuoteTotals;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/** Satu permintaan persetujuan harga beserta keputusannya. Dibuat dan diputuskan lewat method di Quote. */
class QuoteApproval extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['requested_by', 'reason', 'subtotal', 'discount', 'other_items'];

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return [
            'status' => ApprovalStatus::class,
            'subtotal' => 'integer',
            'discount' => 'integer',
            'other_items' => 'array',
            'decided_at' => 'datetime',
        ];
    }

    protected function workspaceReferences(): array
    {
        return ['quote_id' => 'quotes', 'requested_by' => 'memberships', 'decided_by' => 'memberships'];
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class)->withTrashed();
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** Diskon yang lebih kecil dari yang disetujui tidak perlu diminta lagi; lebih besar (persen atau rupiah) perlu. */
    public function covers(Quote $quote): bool
    {
        return $this->status === ApprovalStatus::Approved
            && $quote->reduction() <= $this->discount
            && $quote->discountPercent() <= QuoteTotals::discountPercent($this->subtotal, $this->discount);
    }

    /**
     * Barang di luar katalog tidak punya harga pembanding, jadi yang berlaku hanya yang persis sama dengan yang disetujui.
     *
     * @param  Collection<int, QuoteItem>  $items
     */
    public function coversItems(Collection $items): bool
    {
        $approved = array_count_values($this->other_items ?? []);

        return $this->status === ApprovalStatus::Approved
            && $items->countBy(fn (QuoteItem $item): string => $item->signature())
                ->every(fn (int $count, string $signature): bool => $count <= ($approved[$signature] ?? 0));
    }

    public function subject(): string
    {
        return self::describe($this->subtotal, $this->discount, count($this->other_items ?? []));
    }

    /** Contoh: "Diskon 20% (Rp 2.000.000) dan 2 barang di luar katalog". */
    public static function describe(int $subtotal, int $discount, int $otherItems): string
    {
        return collect([
            $discount > 0 || $otherItems === 0 ? 'Diskon '.QuoteTotals::discountText($subtotal, $discount) : null,
            $otherItems > 0 ? "{$otherItems} barang di luar katalog" : null,
        ])->filter()->join(' dan ');
    }
}
