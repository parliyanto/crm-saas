<?php

namespace App\Models\Concerns;

use App\Enums\Role;
use App\Enums\SubscriptionStatus;
use App\Models\Invitation;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\User;
use App\Support\CurrentWorkspace;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Masa aktif sebuah workspace. Statusnya dihitung dari tanggal, jadi akses tertutup
 * tepat waktu tanpa menunggu scheduler. Aturan di status() dan withStatus() harus sama
 * (dijaga BillingTest).
 */
trait HasSubscription
{
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Penerima email tagihan.
     *
     * @return Collection<int, User>
     */
    public function billingContacts(): Collection
    {
        return $this->users()
            ->wherePivot('role', Role::Admin->value)
            ->when(config('crm.verify_email'), fn (Builder $query) => $query->whereNotNull('users.email_verified_at'))
            ->get();
    }

    public function status(): SubscriptionStatus
    {
        $today = LocalTime::today();

        return match (true) {
            $this->isErased() => SubscriptionStatus::Erased,
            $this->isBeingDeleted() => SubscriptionStatus::Closing,
            $this->suspended_at !== null => SubscriptionStatus::Suspended,
            $this->active_until === null => SubscriptionStatus::Unlimited,
            $this->active_until->gte($today) => $this->plan_id ? SubscriptionStatus::Active : SubscriptionStatus::Trial,
            $this->lastDay()->gte($today) => SubscriptionStatus::Grace,
            default => SubscriptionStatus::Expired,
        };
    }

    public function isBlocked(): bool
    {
        return $this->status()->isBlocked();
    }

    /** Hari terakhir CRM masih bisa dibuka. Pelanggan berbayar mendapat kelonggaran beberapa hari. */
    public function lastDay(): ?CarbonImmutable
    {
        return $this->plan_id ? $this->active_until?->addDays((int) config('crm.grace_days')) : $this->active_until;
    }

    // Tanggal di SQLite tersimpan bersama jam 00:00:00, jadi pembandingnya hanya boleh ">=" dan "<".
    #[Scope]
    protected function withStatus(Builder $query, SubscriptionStatus $status): void
    {
        $today = LocalTime::today()->toDateString();
        $graceStart = LocalTime::today()->subDays((int) config('crm.grace_days'))->toDateString();

        if ($status === SubscriptionStatus::Erased) {
            $query->whereNotNull('erased_at');

            return;
        }

        $query->whereNull('erased_at');

        if ($status === SubscriptionStatus::Closing) {
            $query->whereNotNull('delete_after');

            return;
        }

        $query->whereNull('delete_after');

        if ($status === SubscriptionStatus::Suspended) {
            $query->whereNotNull('suspended_at');

            return;
        }

        $query->whereNull('suspended_at');

        match ($status) {
            SubscriptionStatus::Unlimited => $query->whereNull('active_until'),
            SubscriptionStatus::Trial => $query->whereNull('plan_id')->where('active_until', '>=', $today),
            SubscriptionStatus::Active => $query->whereNotNull('plan_id')->where('active_until', '>=', $today),
            SubscriptionStatus::Grace => $query->whereNotNull('plan_id')
                ->where('active_until', '<', $today)
                ->where('active_until', '>=', $graceStart),
            SubscriptionStatus::Expired => $query->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query->whereNull('plan_id')->where('active_until', '<', $today))
                ->orWhere(fn (Builder $query) => $query->whereNotNull('plan_id')->where('active_until', '<', $graceStart))),
        };
    }

    /** Yang masih boleh dipakai. Untuk command dan halaman publik, yang tidak lewat middleware panel. */
    #[Scope]
    protected function accessible(Builder $query): void
    {
        $open = array_filter(SubscriptionStatus::cases(), fn (SubscriptionStatus $status): bool => ! $status->isBlocked());

        $query->where(function (Builder $query) use ($open): void {
            foreach ($open as $status) {
                $query->orWhere(fn (Builder $query) => $query->withStatus($status));
            }
        });
    }

    /** Masa aktifnya habis dalam $days hari, atau sudah lewat. Yang dinonaktifkan manual atau menunggu dihapus tidak dihitung. */
    #[Scope]
    protected function dueWithin(Builder $query, int $days): void
    {
        $query->whereNull(['suspended_at', 'delete_after'])->where('active_until', '<', LocalTime::today()->addDays($days + 1)->toDateString());
    }

    public function setSubscription(?int $planId, ?CarbonInterface $activeUntil): void
    {
        $this->forceFill(['plan_id' => $planId, 'active_until' => $activeUntil?->toDateString()])->save();
        $this->unsetRelation('plan');
    }

    /** Periode yang didapat dari pembayaran hari ini: disambung ke masa aktif, kecuali aksesnya sudah tertutup. */
    public function nextPeriod(int $months): array
    {
        $today = LocalTime::today();
        $continues = $this->active_until !== null && $this->lastDay()->gte($today);
        $start = $continues ? $this->active_until->addDay() : $today;

        return [$start, $start->addMonthsNoOverflow($months)->subDay()];
    }

    public function recordPayment(
        Plan $plan,
        int $months,
        int $amount,
        CarbonInterface $paidOn,
        ?string $note = null,
        ?User $recordedBy = null,
        bool $reactivate = false,
    ): Payment {
        return DB::transaction(function () use ($plan, $months, $amount, $paidOn, $note, $recordedBy, $reactivate): Payment {
            // Dibaca ulang dan dikunci, supaya dua pembayaran bersamaan tidak memakai periode yang sama.
            $fresh = self::lockForUpdate()->findOrFail($this->getKey());
            [$start, $end] = $fresh->nextPeriod($months);
            $payment = $fresh->addPayment($plan, $months, $amount, $paidOn, $start, $end, $note, $recordedBy);

            if ($reactivate && $fresh->isSuspended()) {
                $fresh->reactivate();
            }

            $this->refresh();

            return $payment;
        });
    }

    /**
     * Biaya pindah ke paket yang lebih mahal hari ini tanpa mengubah tanggal berakhirnya: selisih harga
     * dikali sisa masa aktif. Null jika tidak ada yang bisa dinaikkan. Sisa hari dihitung sebagai bagian
     * dari bulan kalendernya, jadi sisa tepat satu bulan selalu tepat satu kali selisih.
     */
    public function upgradeCost(Plan $plan): ?int
    {
        $today = LocalTime::today();

        if ($this->plan_id === null || $this->active_until === null || $this->active_until->lt($today) || $plan->price <= $this->plan->price) {
            return null;
        }

        $difference = $plan->price - $this->plan->price;
        $end = $this->active_until->addDay();
        $months = 0;

        while ($today->addMonthsNoOverflow($months + 1)->lte($end)) {
            $months++;
        }

        $lastMonth = $today->addMonthsNoOverflow($months);
        $daysLeft = (int) $lastMonth->diffInDays($end);
        $daysInMonth = (int) $lastMonth->diffInDays($today->addMonthsNoOverflow($months + 1));

        return $difference * $months + (int) ceil($difference * $daysLeft / $daysInMonth);
    }

    /** Paketnya langsung berganti, tanggal berakhirnya tetap. */
    public function recordUpgrade(Plan $plan, int $amount, CarbonInterface $paidOn, ?string $note = null, ?User $recordedBy = null): Payment
    {
        return DB::transaction(function () use ($plan, $amount, $paidOn, $note, $recordedBy): Payment {
            $fresh = self::lockForUpdate()->findOrFail($this->getKey());
            abort_if($fresh->upgradeCost($plan) === null, 409, 'Paket ini tidak bisa dinaikkan.');

            $payment = $fresh->addPayment($plan, Payment::UPGRADE, $amount, $paidOn, LocalTime::today(), $fresh->active_until, $note, $recordedBy);
            $this->refresh();

            return $payment;
        });
    }

    private function addPayment(
        Plan $plan,
        int $months,
        int $amount,
        CarbonInterface $paidOn,
        CarbonImmutable $start,
        CarbonImmutable $end,
        ?string $note,
        ?User $recordedBy,
    ): Payment {
        $payment = app(CurrentWorkspace::class)->run($this, fn (): Payment => $this->payments()->create([
            'plan_id' => $plan->getKey(),
            'plan_name' => $plan->name,
            'recorded_by' => $recordedBy?->getKey(),
            'amount' => $amount,
            'months' => $months,
            'paid_on' => $paidOn->toDateString(),
            'period_start' => $start->toDateString(),
            'period_end' => $end->toDateString(),
            'note' => $note,
            'previous_plan_id' => $this->plan_id,
            'previous_active_until' => $this->active_until?->toDateString(),
        ]));

        $this->setSubscription($plan->getKey(), $end);

        return $payment;
    }

    /** Batas pengguna dari paketnya; null berarti tanpa batas. Masa coba tidak dibatasi. */
    public function userLimit(): ?int
    {
        return $this->plan?->max_users;
    }

    public function isFull(): bool
    {
        return $this->userLimit() !== null && $this->users()->count() >= $this->userLimit();
    }

    public function canInvite(string $email): bool
    {
        $left = $this->seatsLeft([$email]);

        return $left === null || $left > 0;
    }

    /**
     * Sisa kuota untuk mengundang; null berarti tanpa batas. Undangan yang belum diterima ikut dihitung,
     * supaya tidak ada yang diundang lalu ditolak, kecuali untuk $emails yang akan diundang ulang.
     *
     * @param  list<string>  $emails
     */
    public function seatsLeft(array $emails = []): ?int
    {
        if ($this->userLimit() === null) {
            return null;
        }

        $pending = Invitation::withoutGlobalScopes()
            ->where('workspace_id', $this->getKey())
            ->where('expires_at', '>', now())
            ->whereNotIn('email', array_map(mb_strtolower(...), $emails))
            ->count();

        return max(0, $this->userLimit() - $this->users()->count() - $pending);
    }
}
