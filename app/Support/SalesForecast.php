<?php

namespace App\Support;

use App\Enums\Role;
use App\Enums\StageType;
use App\Models\Deal;
use App\Models\Stage;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Target dan perkiraan omzet satu bulan. Perkiraan = nilai deal berjalan yang diperkirakan closing
 * di bulan itu, dikali peluang menang tahapnya. Angka menang dan target diambil dari SalesReport.
 */
class SalesForecast
{
    public const OUTLOOK_MONTHS = 6;

    public const DEAL_ROWS = 20;

    /** @var Collection<int, Stage> */
    private readonly Collection $stages;

    /** @param string $month contoh: 2026-12 */
    public function __construct(private readonly User $user, private readonly string $month)
    {
        $this->stages = Stage::where('type', StageType::Open)->get()->keyBy('id');
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $seesEveryone = (bool) $this->user->currentRole()?->managesAllRecords();
        $isPast = $this->month < LocalTime::month();
        $report = $this->report($this->month);
        $won = $report->wonByOwner();
        $targets = $report->targets();
        // Bulan yang sudah lewat tidak punya perkiraan lagi.
        $open = $isPast ? collect() : $this->open($this->month, $this->month);
        $row = fn (string $name, callable $belongs): array => ['name' => $name, ...$this->summary(
            (int) $won->filter(fn (int $value, int|string $id): bool => $belongs((int) $id))->sum(),
            (int) $targets->filter(fn (int $value, int|string $id): bool => $belongs((int) $id))->sum(),
            $open->filter(fn (array $group): bool => $belongs($group['owner_id'])),
        )];

        $team = null;

        if ($seesEveryone) {
            $members = app(CurrentWorkspace::class)->get()->users()->orderBy('name')->get();
            $ids = $members->modelKeys();
            $team = $members
                ->map(fn (User $member): array => [
                    ...$row($member->name, fn (int $id): bool => $id === $member->id),
                    'always' => $member->pivot->role === Role::Sales->value,
                ])
                ->push([...$row(SalesReport::NO_OWNER, fn (int $id): bool => ! in_array($id, $ids, true)), 'always' => false])
                ->filter(fn (array $person): bool => $person['always'] || $person['target'] + $person['won'] + $person['deals'] > 0)
                ->sortBy([['projection', 'desc'], ['target', 'desc']])
                ->values()->all();
        }

        $names = Stage::labels();

        return [
            'isPast' => $isPast,
            ...$row('Total', fn (int $id): bool => true),
            'team' => $team,
            'list' => $isPast ? collect() : $this->expectedIn($this->month, $this->month)
                ->with(['contact', 'owner', 'stage'])->orderByDesc('value')->orderBy('id')->limit(self::DEAL_ROWS)->get()
                ->map(fn (Deal $deal): array => ['deal' => $deal, 'stage' => $names[$deal->stage_id], 'weighted' => $this->weigh($deal->value, $deal->stage_id)]),
            'outlook' => $this->outlook(),
            'undated' => $this->openDeals()->whereNull('expected_close_date')->count(),
            'passed' => $this->openDeals()->where('expected_close_date', '<', LocalTime::month().'-01')->count(),
        ];
    }

    /** @return list<array<string, mixed>> bulan ini dan beberapa bulan ke depan */
    private function outlook(): array
    {
        $months = array_map(LocalTime::month(...), range(0, self::OUTLOOK_MONTHS - 1));
        $open = $this->open($months[0], end($months))->groupBy('month');

        return array_map(function (string $month) use ($open): array {
            $report = $this->report($month);

            return [
                'month' => $month,
                'name' => LocalTime::monthName($month),
                ...$this->summary((int) $report->wonByOwner()->sum(), (int) $report->targets()->sum(), $open->get($month, collect())),
            ];
        }, $months);
    }

    /** @return array{won: int, target: int, deals: int, value: int, weighted: int, projection: int} */
    private function summary(int $won, int $target, Collection $open): array
    {
        $weighted = (int) $open->sum('weighted');

        return [
            'won' => $won,
            'target' => $target,
            'deals' => (int) $open->sum('deals'),
            'value' => (int) $open->sum('value'),
            'weighted' => $weighted,
            'projection' => $won + $weighted,
        ];
    }

    private function report(string $month): SalesReport
    {
        return new SalesReport($this->user, [LocalTime::dayStart("{$month}-01"), LocalTime::dayStart(LocalTime::nextMonth($month).'-01')]);
    }

    private function openDeals(): Builder
    {
        return Deal::query()->visibleTo($this->user)->whereIn('stage_id', $this->stages->modelKeys());
    }

    private function expectedIn(string $from, string $until): Builder
    {
        return $this->openDeals()
            ->where('expected_close_date', '>=', "{$from}-01")
            ->where('expected_close_date', '<', LocalTime::nextMonth($until).'-01');
    }

    /** @return Collection<int, array{month: string, owner_id: int, deals: int, value: int, weighted: int}> */
    private function open(string $from, string $until): Collection
    {
        return $this->expectedIn($from, $until)
            ->toBase()
            ->selectRaw('expected_close_date, stage_id, owner_id, count(*) as deals, sum(value) as value')
            ->groupBy('expected_close_date', 'stage_id', 'owner_id')
            ->get()
            ->map(fn (object $group): array => [
                'month' => substr($group->expected_close_date, 0, 7),
                'owner_id' => (int) $group->owner_id,
                'deals' => (int) $group->deals,
                'value' => (int) $group->value,
                'weighted' => $this->weigh((int) $group->value, $group->stage_id),
            ]);
    }

    private function weigh(int $value, int $stageId): int
    {
        return intdiv($value * $this->stages[$stageId]->probability, 100);
    }
}
