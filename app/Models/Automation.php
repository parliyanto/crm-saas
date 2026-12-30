<?php

namespace App\Models;

use App\Enums\ActivityType;
use App\Enums\AutomationAction;
use App\Enums\AutomationRecipient;
use App\Enums\AutomationTrigger;
use App\Enums\LeadSource;
use App\Enums\StageType;
use App\Models\Concerns\BelongsToWorkspace;
use App\Support\Rupiah;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Aturan "kalau ... maka ...". Dijalankan oleh App\Support\AutomationRunner. */
class Automation extends Model
{
    use BelongsToWorkspace;

    public const MAX = 50;

    protected $fillable = [
        'is_active', 'trigger', 'stage_id', 'wait_days', 'source', 'min_value',
        'action', 'title', 'activity_type', 'due_days', 'due_hour', 'recipient', 'user_id', 'target_stage_id', 'tag_id',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'trigger' => AutomationTrigger::class,
            'wait_days' => 'integer',
            'source' => LeadSource::class,
            'min_value' => 'integer',
            'action' => AutomationAction::class,
            'activity_type' => ActivityType::class,
            'due_days' => 'integer',
            'due_hour' => 'integer',
            'recipient' => AutomationRecipient::class,
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $automation): void {
            // Sisa isian dari pilihan sebelumnya dikosongkan, supaya tidak diam-diam ikut menyaring.
            $used = [
                ...match ($automation->trigger) {
                    AutomationTrigger::DealStage => ['stage_id', 'min_value'],
                    AutomationTrigger::DealStale => ['stage_id', 'wait_days', 'min_value'],
                    AutomationTrigger::ContactCreated => ['source'],
                    default => ['min_value'],
                },
                ...match ($automation->action) {
                    AutomationAction::FollowUp => ['title', 'activity_type', 'due_days', 'due_hour', 'recipient'],
                    AutomationAction::Notify => ['title', 'recipient'],
                    AutomationAction::MoveStage => ['target_stage_id'],
                    AutomationAction::AddTag => ['tag_id'],
                },
            ];

            if (in_array('recipient', $used, true) && $automation->recipient === AutomationRecipient::Member) {
                $used[] = 'user_id';
            }

            foreach (array_diff($automation->getFillable(), ['is_active', 'trigger', 'action'], $used) as $column) {
                $automation->{$column} = null;
            }

            $automation->min_value = $automation->min_value ?: null;
        });
    }

    protected function workspaceReferences(): array
    {
        return ['stage_id' => 'stages', 'target_stage_id' => 'stages', 'tag_id' => 'tags', 'user_id' => 'memberships'];
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(Stage::class);
    }

    public function targetStage(): BelongsTo
    {
        return $this->belongsTo(Stage::class);
    }

    public function tag(): BelongsTo
    {
        return $this->belongsTo(Tag::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function runs(): HasMany
    {
        return $this->hasMany(AutomationRun::class);
    }

    /** Apakah kejadian pada $subject memenuhi syarat aturan ini. */
    public function matches(Deal|Contact $subject): bool
    {
        if ($subject instanceof Contact) {
            return $this->source === null || $this->source === $subject->source;
        }

        return ($this->trigger !== AutomationTrigger::DealStage || $this->stage_id === $subject->stage_id)
            && $subject->value >= (int) $this->min_value;
    }

    /**
     * Deal yang sudah diam cukup lama dan belum diproses aturan ini sejak masuk ke tahapnya.
     *
     * @return Builder<Deal>
     */
    public function staleDeals(): Builder
    {
        return Deal::query()
            ->where('stage_changed_at', '<=', now()->subDays($this->wait_days))
            ->where('value', '>=', (int) $this->min_value)
            ->when(
                $this->stage_id,
                fn (Builder $query) => $query->where('stage_id', $this->stage_id),
                fn (Builder $query) => $query->whereIn('stage_id', Stage::where('type', StageType::Open)->select('id')),
            )
            ->when($this->exists, fn (Builder $query) => $query->whereNotExists(
                AutomationRun::query()
                    ->where('automation_id', $this->getKey())
                    ->whereColumn('automation_runs.deal_id', 'deals.id')
                    ->whereColumn('automation_runs.created_at', '>', 'deals.stage_changed_at'),
            ));
    }

    public function describeTrigger(): string
    {
        $stage = self::stageName($this->stage);
        $text = match ($this->trigger) {
            AutomationTrigger::DealStage => 'Deal masuk ke tahap '.($stage ?? '(sudah dihapus)'),
            AutomationTrigger::DealStale => $stage
                ? "Deal sudah {$this->wait_days} hari di tahap {$stage}"
                : "Deal berjalan sudah {$this->wait_days} hari tidak pindah tahap",
            AutomationTrigger::ContactCreated => 'Ada kontak baru'.($this->source ? " dari {$this->source->getLabel()}" : ''),
            default => $this->trigger->getLabel(),
        };

        return $text.($this->min_value ? ', nilai deal minimal '.Rupiah::format($this->min_value) : '');
    }

    private static function stageName(?Stage $stage): ?string
    {
        return $stage ? Stage::labels()[$stage->id] : null;
    }

    public function describeAction(): string
    {
        $recipient = match ($this->recipient) {
            AutomationRecipient::Owner => 'penanggung jawabnya',
            AutomationRecipient::Managers => 'semua manajer dan admin',
            AutomationRecipient::Member => $this->user->name ?? 'admin',
            null => '',
        };

        return match ($this->action) {
            AutomationAction::FollowUp => "Buat follow-up \"{$this->title}\" "
                .($this->due_days ? "{$this->due_days} hari kemudian" : 'hari itu juga')
                .sprintf(', jam %02d.00', $this->due_hour).", untuk {$recipient}",
            AutomationAction::Notify => "Beri tahu {$recipient}: \"{$this->title}\"",
            AutomationAction::MoveStage => 'Pindahkan deal ke tahap '.(self::stageName($this->targetStage) ?? '(sudah dihapus)'),
            AutomationAction::AddTag => 'Beri tag '.($this->tag->name ?? '(sudah dihapus)').' pada kontaknya',
        };
    }
}
