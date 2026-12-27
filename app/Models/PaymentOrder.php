<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pembayaran online yang diminta admin perusahaan. Hanya dibuat dan diubah lewat Checkout. */
class PaymentOrder extends Model
{
    use BelongsToWorkspace;

    protected $fillable = [
        'plan_id', 'payment_id', 'code', 'mode', 'status', 'plan_name', 'months', 'amount', 'url',
        'method', 'expires_at', 'checked_at', 'paid_at', 'problem', 'resolved_at',
        'upgrade_from_plan_id', 'upgrade_until',
    ];

    protected $attributes = [
        'status' => 'pending', 'payment_id' => null, 'url' => null, 'method' => null,
        'checked_at' => null, 'paid_at' => null, 'problem' => null, 'resolved_at' => null,
        'upgrade_from_plan_id' => null, 'upgrade_until' => null,
    ];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'months' => 'integer',
            'amount' => 'integer',
            'expires_at' => 'immutable_datetime',
            'checked_at' => 'datetime',
            'paid_at' => 'datetime',
            'resolved_at' => 'datetime',
            'upgrade_until' => 'immutable_date',
        ];
    }

    protected function workspaceReferences(): array
    {
        return ['payment_id' => 'payments'];
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** Masih bisa dibayar. */
    #[Scope]
    protected function open(Builder $query, string $mode): void
    {
        $query->where('mode', $mode)->where('status', OrderStatus::Pending)->where('expires_at', '>', now());
    }

    #[Scope]
    protected function needsAttention(Builder $query): void
    {
        $query->whereNotNull('problem')->whereNull('resolved_at');
    }

    public function isOpen(): bool
    {
        return $this->status === OrderStatus::Pending && $this->expires_at->isFuture();
    }

    public function hasOpenProblem(): bool
    {
        return $this->problem !== null && $this->resolved_at === null;
    }

    public function label(): string
    {
        return $this->isUpgrade() ? "Naik ke paket {$this->plan_name}" : "Paket {$this->plan_name}, {$this->months} bulan";
    }

    public function isUpgrade(): bool
    {
        return $this->months === Payment::UPGRADE;
    }

    public function methodLabel(): ?string
    {
        return match ($this->method) {
            null => null,
            'credit_card' => 'kartu',
            'bank_transfer', 'echannel' => 'virtual account',
            'gopay' => 'GoPay',
            'shopeepay' => 'ShopeePay',
            'qris', 'other_qris' => 'QRIS',
            'cstore' => 'minimarket',
            default => str_replace('_', ' ', $this->method),
        };
    }
}
