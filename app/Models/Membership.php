<?php

namespace App\Models;

use App\Enums\Role;
use App\Models\Concerns\BelongsToWorkspace;
use App\Support\ChangeLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Membership extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['user_id', 'role'];

    protected function casts(): array
    {
        return ['role' => Role::class];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function changeRole(Role $role): void
    {
        DB::transaction(function () use ($role): void {
            if ($role !== Role::Admin) {
                $this->ensureNotLastAdmin();
            }

            $this->update(['role' => $role]);
        });
    }

    /** Mengeluarkan anggota; kontak, deal, penawaran, tagihan, tiket, dan target miliknya dialihkan ke $heir. */
    public function removeAndTransferTo(User $heir): void
    {
        ChangeLog::as('pengalihan data anggota yang keluar', fn () => DB::transaction(function () use ($heir): void {
            $this->ensureNotLastAdmin();

            foreach ([Contact::class, Deal::class, Quote::class, Invoice::class, Ticket::class] as $model) {
                ChangeLog::transferring($model, $this->user, $heir);
                $model::withTrashed()
                    ->where('owner_id', $this->user_id)
                    ->update(['owner_id' => $heir->getKey()]);
            }

            // Riwayat yang sudah selesai tetap atas nama yang mengerjakan.
            Activity::whereNull('completed_at')
                ->where('owner_id', $this->user_id)
                ->update(['owner_id' => $heir->getKey()]);

            // Deal-nya pindah ke $heir, jadi targetnya juga, supaya jumlah tim tetap cocok.
            foreach (SalesTarget::where('user_id', $this->user_id)->get() as $target) {
                $existing = SalesTarget::where('user_id', $heir->getKey())->where('month', $target->month)->value('amount');
                SalesTarget::set($heir->getKey(), [$target->month], (int) $existing + $target->amount);
                $target->delete();
            }

            Automation::where('user_id', $this->user_id)->update(['user_id' => $heir->getKey()]);
            Report::where('user_id', $this->user_id)->update(['user_id' => $heir->getKey()]);

            // Kuncinya tetap jalan; data barunya masuk ke $heir.
            ApiKey::where('owner_id', $this->user_id)->update(['owner_id' => $heir->getKey()]);

            // Gilirannya dilewati, kecuali tidak ada orang lain lagi.
            foreach (WebForm::all() as $form) {
                $form->update(['assignees' => array_diff($form->assignees, [$this->user_id]) ?: [$heir->getKey()]]);
            }

            // Tautannya bisa jadi masih ia simpan, jadi tanpa ini ia bisa bergabung lagi.
            InviteLink::query()->delete();

            $this->delete();
        }));
    }

    private function ensureNotLastAdmin(): void
    {
        $admins = self::where('role', Role::Admin)->lockForUpdate()->pluck('id');

        if ($admins->count() === 1 && $admins->first() === $this->getKey()) {
            throw ValidationException::withMessages([
                'role' => 'Workspace harus punya minimal satu admin.',
            ]);
        }
    }
}
