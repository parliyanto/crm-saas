<?php

namespace App\Models;

use App\Enums\ActivityType;
use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasOwner;
use App\Support\LocalTime;
use Database\Factories\ActivityFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class Activity extends Model
{
    /** @use HasFactory<ActivityFactory> */
    use BelongsToWorkspace, HasFactory, HasOwner;

    protected $fillable = [
        'deal_id', 'contact_id', 'quote_id', 'owner_id', 'type', 'title', 'notes', 'result', 'due_at', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => ActivityType::class,
            'due_at' => 'datetime',
            'completed_at' => 'datetime',
            'reminded_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $activity): void {
            if ($activity->deal_id && ! $activity->contact_id) {
                $activity->contact_id = Deal::whereKey($activity->deal_id)->value('contact_id');
            }

            // Dijadwalkan ulang berarti perlu diingatkan lagi.
            if ($activity->exists && $activity->isDirty('due_at')) {
                $activity->reminded_at = null;
            }
        });
    }

    protected function workspaceReferences(): array
    {
        return [
            'deal_id' => 'deals',
            'contact_id' => 'contacts',
            'quote_id' => 'quotes',
            'owner_id' => 'memberships',
        ];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    /**
     * Sales melihat aktivitasnya sendiri, ditambah riwayat pada deal dan kontak miliknya
     * (misalnya yang dialihkan dari sales lain).
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        if ($user->currentRole()?->managesAllRecords()) {
            return;
        }

        $query->where(fn (Builder $query) => $query
            ->where($this->qualifyColumn('owner_id'), $user->getKey())
            ->orWhereHas('deal', fn (Builder $query) => $query->where('owner_id', $user->getKey()))
            ->orWhere(fn (Builder $query) => $query
                ->whereNull($this->qualifyColumn('deal_id'))
                ->whereHas('contact', fn (Builder $query) => $query->where('owner_id', $user->getKey()))));
    }

    /** Follow-up yang belum dikerjakan, kecuali yang deal-nya sudah dihapus. */
    #[Scope]
    protected function planned(Builder $query): void
    {
        $query->whereNull($this->qualifyColumn('completed_at'))
            ->whereNotNull($this->qualifyColumn('due_at'))
            ->where(fn (Builder $query) => $query
                ->whereNull($this->qualifyColumn('deal_id'))
                ->orWhereHas('deal'));
    }

    /** Yang harus dikerjakan hari ini, termasuk yang terlambat. */
    #[Scope]
    protected function dueToday(Builder $query): void
    {
        $query->planned()->where($this->qualifyColumn('due_at'), '<=', LocalTime::endOfToday());
    }

    public function isOverdue(): bool
    {
        return $this->completed_at === null && $this->due_at !== null && $this->due_at->isPast();
    }

    /** @param array{title: string, type: ActivityType|string, due_at: mixed}|null $next */
    public function complete(?string $result = null, ?array $next = null): void
    {
        if ($this->completed_at !== null) {
            return;
        }

        DB::transaction(function () use ($result, $next): void {
            $this->update(['result' => $result, 'completed_at' => now()]);

            if ($next) {
                self::create([
                    ...$next,
                    'deal_id' => $this->deal_id,
                    'contact_id' => $this->contact_id,
                    'quote_id' => $this->quote_id,
                    'owner_id' => $this->owner_id,
                ]);
            }
        });
    }
}
