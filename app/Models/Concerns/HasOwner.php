<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Data yang punya penanggung jawab (sales). */
trait HasOwner
{
    public static function bootHasOwner(): void
    {
        static::creating(function (self $model): void {
            $model->owner_id ??= auth()->id();
        });
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** Sales hanya melihat miliknya; manajer dan admin melihat semua. */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        if (! $user->currentRole()?->managesAllRecords()) {
            $query->where($this->qualifyColumn('owner_id'), $user->getKey());
        }
    }
}
