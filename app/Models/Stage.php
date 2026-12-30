<?php

namespace App\Models;

use App\Enums\StageType;
use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Stage extends Model
{
    use BelongsToWorkspace;

    public const DEFAULT_PROBABILITY = 50;

    protected $fillable = ['pipeline_id', 'name', 'type', 'position', 'probability'];

    protected function casts(): array
    {
        return ['type' => StageType::class, 'probability' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $stage): void {
            if (! $stage->exists) {
                $stage->pipeline_id ??= Pipeline::withoutGlobalScopes()->where('workspace_id', $stage->workspace_id)->ordered()->value('id');
            }

            // Peluang hanya berarti untuk deal yang masih berjalan.
            $stage->probability = $stage->type === StageType::Open ? $stage->probability ?? self::DEFAULT_PROBABILITY : null;
        });
    }

    protected function workspaceReferences(): array
    {
        return ['pipeline_id' => 'pipelines'];
    }

    /** Urut menurut pipeline, lalu urutan di dalam pipeline-nya. */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderBy(Pipeline::withoutGlobalScopes()->select('position')->whereColumn('pipelines.id', 'stages.pipeline_id'))
            ->orderBy('pipeline_id')->orderBy('position')->orderBy('id');
    }

    /** @return array<int, string>|array<string, array<int, string>> pilihan tahap, dikelompokkan kalau pipeline-nya lebih dari satu */
    public static function options(): array
    {
        $pipelines = Pipeline::options();
        $stages = self::query()->ordered()->get();

        return count($pipelines) > 1
            ? $stages->groupBy(fn (self $stage): string => $pipelines[$stage->pipeline_id])->map->pluck('name', 'id')->toArray()
            : $stages->pluck('name', 'id')->all();
    }

    /** @return array<int, string> id => nama yang tidak tertukar: ditambah nama pipeline kalau ada beberapa */
    public static function labels(): array
    {
        $pipelines = Pipeline::options();

        return self::query()->ordered()->get()
            ->mapWithKeys(fn (self $stage): array => [$stage->id => count($pipelines) > 1 ? "{$stage->name} ({$pipelines[$stage->pipeline_id]})" : $stage->name])
            ->all();
    }

    public function pipeline(): BelongsTo
    {
        return $this->belongsTo(Pipeline::class);
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }

    /** Alasan tahap ini tidak bisa dihapus, atau null kalau boleh. */
    public function deletionBlocker(): ?string
    {
        if ($this->deals()->withTrashed()->exists()) {
            return 'Masih ada deal di tahap ini (termasuk yang sudah dihapus). Pindahkan dulu.';
        }

        if (self::where('pipeline_id', $this->pipeline_id)->where('type', $this->type)->count() <= 1) {
            return "Minimal harus ada satu tahap berjenis \"{$this->type->getLabel()}\" di tiap pipeline.";
        }

        if (Automation::where('stage_id', $this->id)->orWhere('target_stage_id', $this->id)->exists()) {
            return 'Tahap ini dipakai di Otomatisasi. Ubah atau hapus aturannya dulu.';
        }

        return null;
    }
}
