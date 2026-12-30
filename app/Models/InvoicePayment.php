<?php

namespace App\Models;

use App\Enums\InvoicePaymentMethod;
use App\Models\Concerns\BelongsToWorkspace;
use App\Support\ChangeLog;
use App\Support\Rupiah;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Uang yang diterima untuk satu tagihan. Hanya dibuat dan dihapus lewat Invoice. */
class InvoicePayment extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['amount', 'paid_on', 'method', 'note'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'paid_on' => 'date', 'method' => InvoicePaymentMethod::class];
    }

    protected static function booted(): void
    {
        static::created(fn (self $payment) => $payment->recordHistory(null, $payment->describe()));
        static::deleted(fn (self $payment) => $payment->recordHistory($payment->describe(), null));
    }

    protected function workspaceReferences(): array
    {
        return ['invoice_id' => 'invoices', 'recorded_by' => 'memberships'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    private function recordHistory(?string $from, ?string $to): void
    {
        ChangeLog::part(Invoice::class, $this->invoice_id, "payment_{$this->id}", 'Pembayaran', $from, $to);
    }

    /** Contoh: "Rp 500.000, 3 Jan 2027, Transfer bank". */
    private function describe(): string
    {
        return Rupiah::format($this->amount).', '.$this->paid_on->translatedFormat('j M Y').', '.$this->method->getLabel();
    }
}
