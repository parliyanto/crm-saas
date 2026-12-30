<?php

namespace App\Models;

use App\Enums\AutomationTrigger;
use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasCustomFields;
use App\Models\Concerns\HasOwner;
use App\Models\Concerns\RecordsHistory;
use App\Support\AutomationRunner;
use Database\Factories\DealFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Deal extends Model
{
    /** @use HasFactory<DealFactory> */
    use BelongsToWorkspace, HasCustomFields, HasFactory, HasOwner, RecordsHistory, SoftDeletes;

    protected const HISTORY = [
        'title' => 'Judul', 'stage_id' => 'Tahap', 'value' => 'Nilai', 'contact_id' => 'Kontak', 'company_id' => 'Perusahaan',
        'owner_id' => 'Penanggung jawab', 'expected_close_date' => 'Perkiraan closing', 'lost_reason' => 'Alasan gagal', 'notes' => 'Catatan',
    ];

    protected $fillable = [
        'stage_id', 'contact_id', 'company_id', 'owner_id', 'title', 'value',
        'expected_close_date', 'lost_reason', 'notes', 'custom',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'integer',
            'position' => 'float',
            'expected_close_date' => 'date',
            'closed_at' => 'datetime',
            'stage_changed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $deal): void {
            if (! $deal->isDirty('stage_id')) {
                return;
            }

            $deal->stage_changed_at = now();

            // Tanggal penutupan mengikuti jenis tahap, tidak diisi manual.
            $types = Stage::withoutGlobalScopes()->findMany(array_filter([$deal->stage_id, $deal->getOriginal('stage_id')]))->pluck('type', 'id');
            $type = $types->get($deal->stage_id);

            // Pindah antar-tahap sejenis (misal "Deal" ke "Lunas") tidak menggeser tanggalnya ke bulan lain.
            if (! $type?->isClosed()) {
                $deal->closed_at = null;
            } elseif ($deal->closed_at === null || $types->get($deal->getOriginal('stage_id')) !== $type) {
                $deal->closed_at = now();
            }

            // Deal yang baru masuk ke suatu tahap tampil paling atas.
            if (! $deal->isDirty('position')) {
                $deal->position = self::topPosition($deal->stage_id);
            }
        });

        static::created(fn (self $deal) => AutomationRunner::fire(AutomationTrigger::DealStage, $deal));

        static::updated(function (self $deal): void {
            if ($deal->wasChanged('stage_id')) {
                AutomationRunner::fire(AutomationTrigger::DealStage, $deal);
            }
        });
    }

    protected function workspaceReferences(): array
    {
        return [
            'stage_id' => 'stages',
            'contact_id' => 'contacts',
            'company_id' => 'companies',
            'owner_id' => 'memberships',
        ];
    }

    /** Memindahkan deal ke $stage, di antara dua kartu yang mengapitnya. */
    public function moveTo(Stage $stage, ?self $above = null, ?self $below = null): void
    {
        DB::transaction(function () use ($stage, $above, $below): void {
            if ($above && $below && abs($below->position - $above->position) < 1e-6) {
                self::renumber($stage);
                $above->refresh();
                $below->refresh();
            }

            $this->stage_id = $stage->getKey();
            $this->position = match (true) {
                $above && $below => ($above->position + $below->position) / 2,
                $above !== null => $above->position + 1,
                $below !== null => $below->position - 1,
                default => self::topPosition($stage->getKey()),
            };
            $this->save();
        });
    }

    private static function topPosition(int $stageId): float
    {
        return (float) self::withoutGlobalScopes()->where('stage_id', $stageId)->min('position') - 1;
    }

    private static function renumber(Stage $stage): void
    {
        $stage->deals()->orderBy('position')->orderBy('id')->pluck('id')
            ->each(fn (int $id, int $index) => self::whereKey($id)->toBase()->update(['position' => $index]));
    }

    public function historyName(): string
    {
        return $this->title;
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(Stage::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    /** Follow-up terdekat yang belum dikerjakan. */
    public function nextActivity(): HasOne
    {
        return $this->hasOne(Activity::class)->ofMany(
            ['due_at' => 'min'],
            fn (Builder $query) => $query->whereNull('completed_at')->whereNotNull('due_at'),
        );
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
