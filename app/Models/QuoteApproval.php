<?php

namespace App\Models;

use App\Enums\ApprovalStatus;
use App\Models\Concerns\BelongsToWorkspace;
use App\Support\QuoteTotals;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu permintaan persetujuan diskon beserta keputusannya. Dibuat dan diputuskan lewat method di Quote. */
class QuoteApproval extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['requested_by', 'reason', 'subtotal', 'discount'];

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return [
            'status' => ApprovalStatus::class,
            'subtotal' => 'integer',
            'discount' => 'integer',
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
            && $quote->discount <= $this->discount
            && $quote->discountPercent() <= QuoteTotals::discountPercent($this->subtotal, $this->discount);
    }

    /** Contoh: "20% (Rp 2.000.000)". */
    public function amount(): string
    {
        return QuoteTotals::discountText($this->subtotal, $this->discount);
    }
}
