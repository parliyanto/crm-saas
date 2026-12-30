<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Pembayaran langganan. Dibuat lewat Workspace::recordPayment() atau recordUpgrade(), tidak pernah diubah atau dihapus. */
class Payment extends Model
{
    use BelongsToWorkspace;

    /** Isi kolom months untuk naik paket: paketnya berganti tanpa menambah masa aktif. */
    public const UPGRADE = 0;

    protected $fillable = [
        'plan_id', 'recorded_by', 'plan_name', 'amount', 'months', 'paid_on',
        'period_start', 'period_end', 'note', 'previous_plan_id', 'previous_active_until',
    ];

    protected $attributes = ['cancelled_at' => null];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'months' => 'integer',
            'paid_on' => 'immutable_date',
            'period_start' => 'immutable_date',
            'period_end' => 'immutable_date',
            'previous_active_until' => 'immutable_date',
            'cancelled_at' => 'datetime',
        ];
    }

    /** Cara membayar, untuk halaman Langganan, halaman penutupan, dan email. */
    public static function instructions(): string
    {
        return config('crm.payment_info')
            ?: 'Untuk membayar, hubungi '.(config('crm.support_contact') ?: 'penyedia '.config('app.name')).'.';
    }

    public function isUpgrade(): bool
    {
        return $this->months === self::UPGRADE;
    }

    public function receiptNumber(): string
    {
        return "{$this->paid_on->format('Ymd')}-{$this->workspace_id}-{$this->getKey()}";
    }

    public function isOnline(): bool
    {
        return PaymentOrder::withoutGlobalScopes()->where('payment_id', $this->getKey())->exists();
    }

    #[Scope]
    protected function valid(Builder $query): void
    {
        $query->whereNull('cancelled_at');
    }

    /** Hanya yang terakhir, karena periode berikutnya disambung dari yang ini. */
    public function canBeCancelled(): bool
    {
        return $this->cancelled_at === null
            && ! self::withoutGlobalScopes()
                ->where('workspace_id', $this->workspace_id)
                ->where('id', '>', $this->getKey())
                ->whereNull('cancelled_at')
                ->exists();
    }

    /**
     * Membatalkan salah catat dan mengembalikan masa aktif sebelumnya.
     *
     * @return bool false jika masa aktifnya sudah diubah manual, sehingga dibiarkan apa adanya
     */
    public function cancel(): bool
    {
        return DB::transaction(function (): bool {
            $workspace = Workspace::lockForUpdate()->findOrFail($this->workspace_id);

            $this->refresh();
            abort_unless($this->canBeCancelled(), 409);
            $this->forceFill(['cancelled_at' => now()])->save();

            $untouched = $workspace->plan_id === $this->plan_id
                && $workspace->active_until?->toDateString() === $this->period_end->toDateString();

            if ($untouched) {
                $workspace->setSubscription($this->previous_plan_id, $this->previous_active_until);
            }

            return $untouched;
        });
    }
}
