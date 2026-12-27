<?php

namespace App\Support;

use App\Enums\ReportPeriod;
use App\Enums\Role;
use App\Enums\StageType;
use App\Models\Activity;
use App\Models\Deal;
use App\Models\Stage;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Angka penjualan untuk dashboard. Deal berjalan dan follow-up adalah keadaan saat ini;
 * menang dan gagal dihitung dari tanggal penutupan di dalam periode.
 */
class SalesReport
{
    public const TREND_MONTHS = 6;

    private readonly ?int $ownerId;

    /** @var Collection<int, Stage> */
    private readonly Collection $stages;

    /** @param int|null $ownerId hanya milik orang ini; kosong berarti semua yang boleh dilihat $user */
    public function __construct(private readonly User $user, private readonly ReportPeriod $period, ?int $ownerId = null)
    {
        $this->ownerId = $this->seesEveryone() ? $ownerId : $user->getKey();
        $this->stages = Stage::orderBy('position')->get();
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $open = $this->sums(StageType::Open, $this->deals());
        $won = $this->sums(StageType::Won, $this->closedDeals());
        $lost = $this->sums(StageType::Lost, $this->closedDeals());
        // reorder(): PostgreSQL menolak urutan bawaan overdue() pada query yang dikelompokkan.
        $overdue = $this->overdue()->reorder()->toBase()->selectRaw('owner_id, count(*) as total')->groupBy('owner_id')->pluck('total', 'owner_id');

        return [
            'open' => $this->total($open),
            'won' => $this->total($won),
            'lost' => $this->total($lost),
            'winRate' => $this->winRate($won->sum('deals'), $lost->sum('deals')),
            'overdue' => (int) $overdue->sum(),
            'laterToday' => $this->activities()->dueToday()->where('due_at', '>=', now())->count(),
            'stages' => $this->stages->where('type', StageType::Open)->map(fn (Stage $stage): array => [
                'name' => $stage->name,
                ...$this->total($open->where('stage_id', $stage->id)),
            ])->values()->all(),
            'trend' => $this->trend(),
            'team' => $this->seesEveryone() && $this->ownerId === null ? $this->team($open, $won, $lost, $overdue) : null,
        ];
    }

    /** Follow-up yang lewat waktunya, yang paling lama terlambat di atas. */
    public function overdue(): Builder
    {
        return $this->activities()->planned()->where('due_at', '<', now())->orderBy('due_at');
    }

    public function hasDeals(): bool
    {
        return $this->deals()->exists();
    }

    private function seesEveryone(): bool
    {
        return (bool) $this->user->currentRole()?->managesAllRecords();
    }

    private function deals(): Builder
    {
        return Deal::query()
            ->visibleTo($this->user)
            ->when($this->ownerId, fn (Builder $query, int $id) => $query->where('owner_id', $id));
    }

    private function closedDeals(): Builder
    {
        [$start, $end] = $this->period->range();

        return $this->deals()->where('closed_at', '>=', $start)->where('closed_at', '<', $end);
    }

    private function activities(): Builder
    {
        return Activity::query()
            ->visibleTo($this->user)
            ->when($this->ownerId, fn (Builder $query, int $id) => $query->where('owner_id', $id));
    }

    /** @return Collection<int, object{stage_id: int, owner_id: int|null, deals: int, value: int}> */
    private function sums(StageType $type, Builder $deals): Collection
    {
        return $deals->whereIn('stage_id', $this->stageIds($type))
            ->toBase()
            ->selectRaw('stage_id, owner_id, count(*) as deals, sum(value) as value')
            ->groupBy('stage_id', 'owner_id')
            ->get();
    }

    /** @return array<int, int> */
    private function stageIds(StageType $type): array
    {
        return $this->stages->where('type', $type)->modelKeys();
    }

    /** @return array{deals: int, value: int} */
    private function total(Collection $rows): array
    {
        return ['deals' => (int) $rows->sum('deals'), 'value' => (int) $rows->sum('value')];
    }

    /** Persen menang dari semua deal yang sudah selesai. */
    private function winRate(int $won, int $lost): ?int
    {
        return $won + $lost > 0 ? (int) round($won / ($won + $lost) * 100) : null;
    }

    /** @return list<array{month: string, deals: int, value: int}> nilai deal menang per bulan, sampai bulan berjalan */
    private function trend(): array
    {
        $months = range(1 - self::TREND_MONTHS, 0);
        $columns = [];
        $bindings = [];

        foreach ($months as $index => $offset) {
            $inMonth = 'closed_at >= ? and closed_at < ?';
            $columns[] = "sum(case when {$inMonth} then value else 0 end) as value_{$index}";
            $columns[] = "sum(case when {$inMonth} then 1 else 0 end) as deals_{$index}";
            $range = [LocalTime::monthStart($offset), LocalTime::monthStart($offset + 1)];
            array_push($bindings, ...$range, ...$range);
        }

        $row = $this->deals()
            ->whereIn('stage_id', $this->stageIds(StageType::Won))
            ->where('closed_at', '>=', LocalTime::monthStart($months[0]))
            ->toBase()
            ->selectRaw(implode(', ', $columns), $bindings)
            ->first();

        return array_map(fn (int $index, int $offset): array => [
            'month' => LocalTime::monthStart($offset)->timezone(config('crm.timezone'))->translatedFormat('M'),
            'deals' => (int) $row->{"deals_{$index}"},
            'value' => (int) $row->{"value_{$index}"},
        ], array_keys($months), $months);
    }

    /**
     * Satu baris per orang. Semua sales tampil walau belum ada hasilnya; admin dan manajer hanya jika punya angka.
     *
     * @return list<array<string, mixed>>
     */
    private function team(Collection $open, Collection $won, Collection $lost, Collection $overdue): array
    {
        $members = app(CurrentWorkspace::class)->get()->users()->orderBy('name')->get();
        $ids = $members->modelKeys();

        $row = function (string $name, callable $belongs) use ($open, $won, $lost, $overdue): array {
            $mine = fn (Collection $rows): array => $this->total($rows->filter(fn (object $row): bool => $belongs($row->owner_id)));
            [$openTotal, $wonTotal, $lostTotal] = [$mine($open), $mine($won), $mine($lost)];

            return [
                'name' => $name,
                'open' => $openTotal,
                'won' => $wonTotal,
                'lost' => $lostTotal,
                'winRate' => $this->winRate($wonTotal['deals'], $lostTotal['deals']),
                'overdue' => (int) $overdue->filter(fn (int $total, int|string $id): bool => $belongs($id === '' ? null : (int) $id))->sum(),
            ];
        };
        $hasNumbers = fn (array $row): bool => $row['open']['deals'] + $row['won']['deals'] + $row['lost']['deals'] + $row['overdue'] > 0;

        return $members
            ->map(fn (User $member): array => [
                ...$row($member->name, fn (?int $id): bool => $id === $member->id),
                'always' => $member->pivot->role === Role::Sales->value,
            ])
            // Supaya jumlah per orang selalu sama dengan angka totalnya.
            ->push([...$row('Tanpa penanggung jawab', fn (?int $id): bool => ! in_array($id, $ids, true)), 'always' => false])
            ->filter(fn (array $row): bool => $row['always'] || $hasNumbers($row))
            ->sortBy([['won.value', 'desc'], ['open.value', 'desc']])
            ->values()
            ->all();
    }
}
