<?php

namespace App\Models;

use App\Enums\StageType;
use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Alur penjualan dengan tahapnya sendiri. Setiap perusahaan punya minimal satu; yang paling depan adalah yang utama
 * dan dipakai kalau pipeline tidak disebutkan.
 */
class Pipeline extends Model
{
    use BelongsToWorkspace;

    public const DEFAULT_NAME = 'Penjualan';

    public const MAX = 10;

    protected $fillable = ['name', 'position'];

    protected $attributes = ['position' => 0];

    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }

    public static function main(): self
    {
        return self::query()->ordered()->firstOrFail();
    }

    /** @return array<int, string> id => nama, yang utama paling depan */
    public static function options(): array
    {
        return self::query()->ordered()->pluck('name', 'id')->all();
    }

    /** Selama hanya ada satu, nama pipeline tidak perlu ditampilkan di mana pun. */
    public static function hasSeveral(): bool
    {
        return self::count() > 1;
    }

    /** Pipeline baru di urutan terakhir, dengan tahap yang sama seperti $source. */
    public static function createFrom(string $name, self $source): self
    {
        return DB::transaction(function () use ($name, $source): self {
            $pipeline = self::create(['name' => $name, 'position' => (int) self::max('position') + 1]);

            foreach ($source->stages()->orderBy('position')->orderBy('id')->get() as $position => $stage) {
                $pipeline->stages()->create([...$stage->only(['name', 'type', 'probability']), 'position' => $position]);
            }

            return $pipeline;
        });
    }

    /**
     * Tempat untuk tahap baru: tahap berjalan sebelum tahap penutup, tahap penutup paling belakang.
     * Tahap sesudahnya digeser.
     */
    public function makeRoomFor(StageType $type): int
    {
        $last = $this->stages()->when($type === StageType::Open, fn (Builder $query) => $query->where('type', $type))->max('position');
        $position = $last === null ? 0 : $last + 1;
        $this->stages()->where('position', '>=', $position)->increment('position');

        return $position;
    }

    public function makeMain(): void
    {
        DB::transaction(function (): void {
            $others = self::query()->ordered()->whereKeyNot($this->getKey())->pluck('id');

            foreach ([$this->getKey(), ...$others] as $position => $id) {
                self::whereKey($id)->update(['position' => $position]);
            }

            $this->refresh();
        });
    }

    public function stages(): HasMany
    {
        return $this->hasMany(Stage::class);
    }

    /** Alasan pipeline ini tidak bisa dihapus, atau null kalau boleh. */
    public function deletionBlocker(): ?string
    {
        $stages = $this->stages()->pluck('id');

        return match (true) {
            self::whereKeyNot($this->getKey())->doesntExist() => 'Minimal harus ada satu pipeline.',
            Deal::withTrashed()->whereIn('stage_id', $stages)->exists() => 'Masih ada deal di pipeline ini (termasuk yang sudah dihapus). Pindahkan dulu.',
            Automation::whereIn('stage_id', $stages)->orWhereIn('target_stage_id', $stages)->exists() => 'Tahapnya dipakai di Otomatisasi. Ubah atau hapus aturannya dulu.',
            WebForm::where('pipeline_id', $this->getKey())->where('creates_deal', true)->exists() => 'Dipakai di Formulir website. Ubah formulirnya dulu.',
            default => null,
        };
    }

    /** Tahap pertama untuk deal baru. Pipeline yang tidak dikenal dianggap yang utama. */
    public static function firstStageId(?int $pipelineId = null): ?int
    {
        $pipeline = ($pipelineId ? self::find($pipelineId) : null) ?? self::main();

        return $pipeline->stages()->where('type', StageType::Open)->orderBy('position')->orderBy('id')->value('id');
    }
}
