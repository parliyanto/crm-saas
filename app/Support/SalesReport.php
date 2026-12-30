<?php

namespace App\Support;

use App\Enums\LeadSource;
use App\Enums\Role;
use App\Enums\StageType;
use App\Models\Activity;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\SalesTarget;
use App\Models\Stage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Angka penjualan untuk dashboard dan laporan Excel. Deal berjalan dan follow-up adalah keadaan saat ini;
 * menang dan gagal dihitung dari tanggal penutupan di dalam periode.
 */
class SalesReport
{
    public const TREND_MONTHS = 6;

    public const NO_OWNER = 'Tanpa penanggung jawab';

    private readonly ?int $ownerId;

    /** @var Collection<int, Stage> */
    private readonly Collection $stages;

    /** @var array<int, string> */
    private readonly array $stageNames;

    /**
     * @param  array{CarbonImmutable, CarbonImmutable}  $range  awal (termasuk) dan akhir (tidak termasuk), dalam UTC
     * @param  int|null  $ownerId  hanya milik orang ini; kosong berarti semua yang boleh dilihat $user
     */
    public function __construct(private readonly User $user, private readonly array $range, ?int $ownerId = null)
    {
        $this->ownerId = $this->seesEveryone() ? $ownerId : $user->getKey();
        $this->stages = Stage::ordered()->get();
        $this->stageNames = Stage::labels();
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $open = $this->sums(StageType::Open, $this->deals());
        $won = $this->sums(StageType::Won, $this->closedDeals());
        $lost = $this->sums(StageType::Lost, $this->closedDeals());
        $targets = $this->targets();
        // reorder(): PostgreSQL menolak urutan bawaan overdue() pada query yang dikelompokkan.
        $overdue = $this->overdue()->reorder()->toBase()->selectRaw('owner_id, count(*) as total')->groupBy('owner_id')->pluck('total', 'owner_id');

        return [
            'open' => $this->total($open),
            'won' => $this->total($won),
            'lost' => $this->total($lost),
            'winRate' => $this->winRate($won->sum('deals'), $lost->sum('deals')),
            'target' => $targets->sum(),
            'overdue' => (int) $overdue->sum(),
            'laterToday' => $this->activities()->dueToday()->where('due_at', '>=', now())->count(),
            'stages' => $this->openStages($open)->map(fn (Stage $stage): array => [
                'name' => $this->stageNames[$stage->id],
                ...$this->total($open->where('stage_id', $stage->id)),
            ])->values()->all(),
            'trend' => $this->trend(),
            'team' => $this->seesEveryone() && $this->ownerId === null ? $this->team($open, $won, $lost, $overdue, $targets) : null,
        ];
    }

    /**
     * Tahap untuk rekap deal berjalan. Pipeline lain yang tidak sedang dipakai dilewati, supaya daftarnya tidak penuh angka 0.
     *
     * @param  Collection<int, object{stage_id: int, deals: int}>  $open
     * @return Collection<int, Stage>
     */
    private function openStages(Collection $open): Collection
    {
        $main = $this->stages->first()?->pipeline_id;
        $used = $this->stages->whereIn('id', $open->pluck('stage_id'))->pluck('pipeline_id');

        return $this->stages->where('type', StageType::Open)
            ->filter(fn (Stage $stage): bool => $stage->pipeline_id === $main || $used->contains($stage->pipeline_id));
    }

    /** @return Collection<int|string, int> id penanggung jawab (kosong bila tanpa) => nilai deal menang */
    public function wonByOwner(): Collection
    {
        return $this->sums(StageType::Won, $this->closedDeals())->groupBy('owner_id')->map(fn (Collection $rows): int => (int) $rows->sum('value'));
    }

    /** @return Collection<int, int> id orangnya => jumlah target semua bulan di dalam periode */
    public function targets(): Collection
    {
        return SalesTarget::whereIn('month', $this->monthNames()->keys())
            ->when($this->ownerId, fn (Builder $query, int $id) => $query->where('user_id', $id))
            ->toBase()->selectRaw('user_id, sum(amount) as amount')->groupBy('user_id')->pluck('amount', 'user_id')
            ->map(fn (int|string $amount): int => (int) $amount);
    }

    /** Jumlah deal yang selesai di dalam periode. */
    public function closedCount(): int
    {
        return $this->closedDeals()->whereIn('stage_id', $this->closedStageIds())->count();
    }

    /**
     * Rincian deal yang selesai di dalam periode. Semua rekap dihitung dari daftar yang sama,
     * jadi jumlahnya selalu cocok satu sama lain.
     *
     * @return array{deals: Collection<int, array<string, mixed>>, total: array<string, mixed>, months: list<array<string, mixed>>, team: list<array<string, mixed>>, sources: list<array<string, mixed>>}
     */
    public function closed(): array
    {
        $members = app(CurrentWorkspace::class)->get()->users()->orderBy('name')->get();
        $names = $members->pluck('name', 'id');
        $stages = $this->stages->keyBy('id');

        $deals = $this->closedDeals()
            ->whereIn('stage_id', $this->closedStageIds())
            ->select(['id', 'stage_id', 'owner_id', 'title', 'value', 'lost_reason', 'closed_at', 'custom'])
            // Kontak yang sudah dihapus tetap punya nama dan sumber di laporan.
            ->selectSub(Contact::withTrashed()->select('name')->whereColumn('contacts.id', 'deals.contact_id'), 'contact')
            ->selectSub(Contact::withTrashed()->select('source')->whereColumn('contacts.id', 'deals.contact_id'), 'source')
            ->selectSub(Company::withTrashed()->select('name')->whereColumn('companies.id', 'deals.company_id'), 'company')
            ->orderBy('closed_at')->orderBy('id')
            ->toBase()->get()
            ->map(fn (object $deal): array => [
                'closed_at' => CarbonImmutable::parse($deal->closed_at, 'UTC')->timezone(config('crm.timezone')),
                'won' => $stages[$deal->stage_id]->type === StageType::Won,
                'stage' => $this->stageNames[$deal->stage_id],
                'title' => $deal->title,
                'contact' => $deal->contact,
                'company' => $deal->company,
                // Mantan anggota digabung ke satu baris, sama seperti di dashboard.
                'owner_id' => $names->has($deal->owner_id) ? $deal->owner_id : 0,
                'owner' => $names[$deal->owner_id] ?? self::NO_OWNER,
                'source' => LeadSource::tryFrom((string) $deal->source)?->getLabel() ?? 'Belum diisi',
                'value' => (int) $deal->value,
                'lost_reason' => $deal->lost_reason,
                'custom' => json_decode($deal->custom ?? '[]', true),
            ]);

        // Sales yang belum punya hasil tetap tampil, sama seperti di dashboard.
        $always = $this->ownerId === null
            ? $members->filter(fn (User $member): bool => $member->pivot->role === Role::Sales->value)->pluck('name', 'id')
            : collect();

        return [
            'deals' => $deals,
            'total' => $this->outcome('Total', $deals),
            'months' => $this->outcomes($deals, fn (array $deal): string => $deal['closed_at']->format('Y-m'), $this->monthNames()),
            'team' => collect($this->outcomes($deals, fn (array $deal): int => $deal['owner_id'], $always->union($deals->pluck('owner', 'owner_id'))))->sortByDesc('won.value')->values()->all(),
            'sources' => collect($this->outcomes($deals, fn (array $deal): string => $deal['source'], $deals->pluck('source', 'source')))->sortByDesc('won.value')->values()->all(),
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
        [$start, $end] = $this->range;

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

    /** @return array<int, int> */
    private function closedStageIds(): array
    {
        return [...$this->stageIds(StageType::Won), ...$this->stageIds(StageType::Lost)];
    }

    /** @return Collection<string, string> semua bulan di dalam periode, termasuk yang kosong */
    private function monthNames(): Collection
    {
        [$start, $end] = array_map(fn (CarbonImmutable $time): CarbonImmutable => $time->timezone(config('crm.timezone')), $this->range);
        $names = collect();

        for ($month = $start->startOfMonth(); $month < $end; $month = $month->addMonth()) {
            $names->put($month->format('Y-m'), $month->translatedFormat('F Y'));
        }

        return $names;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $deals
     * @param  Collection<int|string, string>  $labels  kunci kelompok => namanya, termasuk yang kosong
     * @return list<array<string, mixed>>
     */
    private function outcomes(Collection $deals, callable $key, Collection $labels): array
    {
        $groups = $deals->groupBy($key);

        return $labels
            ->map(fn (string $label, int|string $key): array => $this->outcome($label, $groups->get($key, collect())))
            ->values()->all();
    }

    /** @return array{label: string, won: array{deals: int, value: int}, lost: array{deals: int, value: int}, winRate: ?int} */
    private function outcome(string $label, Collection $deals): array
    {
        [$won, $lost] = $deals->partition('won')
            ->map(fn (Collection $group): array => ['deals' => $group->count(), 'value' => (int) $group->sum('value')])->all();

        return ['label' => $label, 'won' => $won, 'lost' => $lost, 'winRate' => $this->winRate($won['deals'], $lost['deals'])];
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
    private function team(Collection $open, Collection $won, Collection $lost, Collection $overdue, Collection $targets): array
    {
        $members = app(CurrentWorkspace::class)->get()->users()->orderBy('name')->get();
        $ids = $members->modelKeys();

        $row = function (string $name, callable $belongs) use ($open, $won, $lost, $overdue, $targets): array {
            $mine = fn (Collection $rows): array => $this->total($rows->filter(fn (object $row): bool => $belongs($row->owner_id)));
            [$openTotal, $wonTotal, $lostTotal] = [$mine($open), $mine($won), $mine($lost)];

            return [
                'name' => $name,
                'open' => $openTotal,
                'won' => $wonTotal,
                'lost' => $lostTotal,
                'winRate' => $this->winRate($wonTotal['deals'], $lostTotal['deals']),
                'target' => $targets->filter(fn (int $amount, int $id): bool => $belongs($id))->sum(),
                'overdue' => (int) $overdue->filter(fn (int $total, int|string $id): bool => $belongs($id === '' ? null : (int) $id))->sum(),
            ];
        };
        $hasNumbers = fn (array $row): bool => $row['open']['deals'] + $row['won']['deals'] + $row['lost']['deals'] + $row['overdue'] + $row['target'] > 0;

        return $members
            ->map(fn (User $member): array => [
                ...$row($member->name, fn (?int $id): bool => $id === $member->id),
                'always' => $member->pivot->role === Role::Sales->value,
            ])
            // Supaya jumlah per orang selalu sama dengan angka totalnya.
            ->push([...$row(self::NO_OWNER, fn (?int $id): bool => ! in_array($id, $ids, true)), 'always' => false])
            ->filter(fn (array $row): bool => $row['always'] || $hasNumbers($row))
            ->sortBy([['won.value', 'desc'], ['open.value', 'desc']])
            ->values()
            ->all();
    }
}
