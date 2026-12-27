<?php

namespace App\Models;

use App\Enums\ReportRange;
use App\Enums\ReportSource;
use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Laporan buatan pengguna. Yang disimpan hanya susunannya; angkanya selalu dihitung menurut hak orang yang membuka. */
class Report extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['user_id', 'name', 'is_shared', 'config'];

    protected $attributes = ['is_shared' => false];

    protected function casts(): array
    {
        return ['is_shared' => 'boolean', 'config' => 'array'];
    }

    protected function workspaceReferences(): array
    {
        return ['user_id' => 'memberships'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Miliknya sendiri, ditambah yang dibagikan ke tim. */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        $query->where(fn (Builder $query) => $query->where('user_id', $user->getKey())->orWhere('is_shared', true));
    }

    public function source(): ReportSource
    {
        return ReportSource::from($this->config['source']);
    }

    public function range(): ReportRange
    {
        return ReportRange::from($this->config['range']);
    }
}
