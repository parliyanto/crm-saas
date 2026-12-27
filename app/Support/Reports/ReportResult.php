<?php

namespace App\Support\Reports;

use App\Enums\ReportFieldType;
use App\Enums\ReportRange;
use App\Enums\ReportSource;
use App\Models\User;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Menghitung satu laporan. Data disaring dulu menurut hak $user, dijadikan tabel sementara dengan
 * kolom c_{kunci}, baru dikelompokkan. Jadi semua jenis kolom dihitung dengan cara yang sama.
 */
class ReportResult
{
    public const NONE = '-';

    /** Kelompok terbanyak di tabel; sisanya digabung. */
    public const MAX_GROUPS = 100;

    private const MAX_MONTHS = 120;

    public readonly ReportSource $source;

    /** @var Collection<string, ReportField> */
    public readonly Collection $fields;

    public readonly ?ReportField $group;

    public readonly ?ReportField $measure;

    /** 'count', 'sum', atau 'avg' */
    public readonly string $function;

    public readonly ?ReportField $dateField;

    /** @var array{string, string}|null */
    public readonly ?array $dates;

    /** @var list<ReportField> */
    public readonly array $columns;

    /** @var list<string> bagian yang tidak bisa dihitung karena kolomnya sudah tidak ada */
    public readonly array $missing;

    /** @var list<array{ReportField, array<string, mixed>}> */
    private readonly array $filters;

    /** @param array<string, mixed> $config */
    public function __construct(array $config, private readonly User $user, ?ReportRange $range = null)
    {
        $this->source = ReportSource::from($config['source']);
        $this->fields = ReportFields::for($this->source);
        $missing = [];

        $this->group = filled($config['group'] ?? null) ? $this->fields->get($config['group']) : null;
        $this->group || blank($config['group'] ?? null) || $missing[] = 'pengelompokan';

        [$function, $measure] = [...explode(':', $config['measure'] ?? 'count'), null];
        $this->measure = $measure === null ? null : $this->fields->get($measure);
        $this->function = $this->measure ? $function : 'count';
        $this->measure || $measure === null || $missing[] = 'yang dihitung';

        $this->dateField = $this->fields->get($config['date_field'] ?? '');
        $chosen = $range ?? ReportRange::from($config['range']);
        $this->dates = $chosen->dates($config['from'] ?? null, $config['until'] ?? null);
        $this->dateField || $this->dates === null || $missing[] = 'rentang waktu';

        $filters = [];
        foreach ($config['filters'] ?? [] as $filter) {
            $field = $this->fields->get($filter['field'] ?? '');
            $field ? $filters[] = [$field, $filter] : $missing[] = 'saringan';
        }
        $this->filters = $filters;

        $columns = $this->fields->only($config['columns'] ?? []);
        $this->columns = collect($config['columns'] ?? [])->map(fn (string $key) => $columns->get($key))->filter()->values()->all()
            ?: $this->fields->only(ReportFields::defaultColumns($this->source))->values()->all();
        $this->missing = array_values(array_unique($missing));
    }

    public function measureLabel(): string
    {
        return match ($this->function) {
            'sum' => "Total {$this->lower($this->measure->label)}",
            'avg' => "Rata-rata {$this->lower($this->measure->label)}",
            default => "Jumlah {$this->lower($this->source->getLabel())}",
        };
    }

    public function format(int|float|null $value): string
    {
        return match (true) {
            $value === null => '–',
            $this->function === 'count' => number_format($value, 0, ',', '.'),
            default => $this->measure->number($value),
        };
    }

    /** @return array{count: int, value: int|float|null} */
    public function total(): array
    {
        $row = $this->rows()->selectRaw($this->aggregates())->first();

        return ['count' => (int) $row->total, 'value' => $this->value($row->total, $row->amount, $row->filled)];
    }

    /**
     * Kelompok sesuai urutan tampilnya. Kunci NONE berarti belum diisi; kunci null adalah gabungan sisanya.
     *
     * @return list<array{key: ?string, label: string, count: int, value: int|float|null}>
     */
    public function groups(): array
    {
        if (! $this->group) {
            return [];
        }

        $rows = $this->rows()->selectRaw("grp, {$this->aggregates()}")->groupBy('grp')->get();
        $names = $this->group->type === ReportFieldType::Option ? $this->group->namesFor($rows->pluck('grp')->filter()->values()->all()) : [];

        // Isi yang tidak dikenal lagi (misalnya mantan anggota) dijumlahkan bersama yang belum diisi.
        $groups = $rows
            ->groupBy(fn (object $row): string => match (true) {
                $row->grp === null, $this->group->type === ReportFieldType::Option && ! isset($names[$row->grp]) => self::NONE,
                default => "k{$row->grp}",
            })
            ->map(fn (Collection $rows, string $key): array => $this->merge(
                $key === self::NONE ? self::NONE : substr($key, 1),
                $key === self::NONE ? $this->group->empty : $this->groupLabel(substr($key, 1), $names),
                $rows->map(fn (object $row): array => ['total' => (int) $row->total, 'amount' => $row->amount, 'filled' => (int) $row->filled]),
            ))->values();

        if ($this->group->type->isDate()) {
            return $this->months($groups);
        }

        if ($this->group->options !== null && ! in_array($this->group->key, ['owner', 'source'], true)) {
            $order = array_flip(array_map(strval(...), array_keys($this->group->options)));

            return $groups->sortBy(fn (array $group): int => $order[$group['key']] ?? PHP_INT_MAX)->map($this->withoutParts(...))->values()->all();
        }

        $sorted = $groups->sortBy([fn (array $a, array $b): int => ($b['value'] ?? -INF) <=> ($a['value'] ?? -INF), ['label', 'asc']])->values();

        if ($sorted->count() > self::MAX_GROUPS) {
            $rest = $sorted->slice(self::MAX_GROUPS - 1);
            $sorted = $sorted->take(self::MAX_GROUPS - 1)->push($this->merge(null, "{$rest->count()} lainnya", $rest->pluck('parts')->flatten(1)));
        }

        return $sorted->map($this->withoutParts(...))->all();
    }

    /**
     * Daftar datanya, yang terbaru di atas.
     *
     * @param  ?string  $group  hanya isi kelompok ini
     * @return Collection<int, array{id: int, values: list<mixed>, texts: list<?string>}>
     */
    public function records(int $limit, ?string $group = null): Collection
    {
        $rows = $this->inGroup($this->rows(), $group)->orderByDesc('id')->limit($limit)->get();
        $names = collect($this->columns)->filter(fn (ReportField $field): bool => $field->type === ReportFieldType::Option)
            ->mapWithKeys(fn (ReportField $field): array => [$field->key => $field->namesFor($rows->pluck("c_{$field->key}")->filter()->unique()->values()->all())]);

        return $rows->map(fn (object $row): array => [
            'id' => (int) $row->id,
            'values' => array_map(fn (ReportField $field): mixed => $row->{"c_{$field->key}"}, $this->columns),
            'texts' => array_map(fn (ReportField $field): ?string => $field->display($row->{"c_{$field->key}"}, $names[$field->key] ?? []), $this->columns),
        ]);
    }

    public function count(?string $group = null): int
    {
        return $this->inGroup($this->rows(), $group)->count();
    }

    private function rows(): Builder
    {
        $model = $this->source->model();
        $query = $model::query()->visibleTo($this->user);
        $table = $query->getModel()->getTable();

        foreach ($this->filters as [$field, $filter]) {
            if ($field->filter) {
                [$values, $orNone] = $this->chosen($field, $filter);
                ($field->filter)($query, $values, $orNone);
            }
        }

        $query->select("{$table}.id");

        foreach ($this->fields->whereNull('filter') as $field) {
            $query->selectRaw("{$field->sql} as c_{$field->key}");
        }

        $query->selectRaw(($this->group ? $this->groupSql($this->group) : 'null').' as grp');
        $rows = DB::query()->fromSub($query->toBase(), 'rows');

        foreach ($this->filters as [$field, $filter]) {
            $field->filter || $this->filter($rows, $field, $filter);
        }

        if ($this->dateField && $this->dates) {
            [$from, $until] = $this->dateField->type === ReportFieldType::DateTime
                ? array_map(fn (string $date) => LocalTime::dayStart($date), $this->dates)
                : $this->dates;
            $rows->where("c_{$this->dateField->key}", '>=', $from)->where("c_{$this->dateField->key}", '<', $until);
        }

        return $rows;
    }

    /** @param array<string, mixed> $filter */
    private function filter(Builder $rows, ReportField $field, array $filter): void
    {
        $column = "c_{$field->key}";

        if ($field->type->isNumeric()) {
            $rows->when(is_numeric($filter['min'] ?? null), fn (Builder $query) => $query->where($column, '>=', $filter['min'] + 0))
                ->when(is_numeric($filter['max'] ?? null), fn (Builder $query) => $query->where($column, '<=', $filter['max'] + 0));

            return;
        }

        if ($field->type === ReportFieldType::Text) {
            $rows->when(filled($filter['text'] ?? null), fn (Builder $query) => $query->whereLike($column, "%{$filter['text']}%"));

            return;
        }

        [$values, $orNone] = $this->chosen($field, $filter);
        $rows->where(fn (Builder $query) => $query
            ->whereIn($column, $values)
            ->when($orNone, fn (Builder $query) => $query->orWhere(fn (Builder $query) => $this->none($query, $field, $column))));
    }

    /**
     * Pilihan yang sudah tidak ada dibuang, dan "belum diisi" dipisahkan.
     *
     * @param  array<string, mixed>  $filter
     * @return array{list<int|string>, bool}
     */
    private function chosen(ReportField $field, array $filter): array
    {
        $values = array_map(strval(...), $filter['values'] ?? []);

        return [
            array_values(array_filter(array_keys($field->options), fn (int|string $key): bool => in_array((string) $key, $values, true))),
            in_array(self::NONE, $values, true),
        ];
    }

    private function none(Builder $query, ReportField $field, string $column): void
    {
        $query->whereNull($column)->when($field->options, fn (Builder $query) => $query->orWhereNotIn($column, array_keys($field->options)));
    }

    private function inGroup(Builder $rows, ?string $group): Builder
    {
        return match (true) {
            $group === null || ! $this->group => $rows,
            $group === self::NONE => $rows->where(fn (Builder $query) => $this->none($query, $this->group, 'grp')),
            // Id yang diketik sembarangan di alamat akan ditolak PostgreSQL kalau tidak disaring.
            $this->group->names !== null => $rows->where('grp', (int) $group),
            $this->group->options !== null && ! array_key_exists($group, $this->group->options) => $rows->whereRaw('1 = 0'),
            default => $rows->where('grp', $group),
        };
    }

    private function groupSql(ReportField $field): string
    {
        return match ($field->type) {
            ReportFieldType::Date => "substr(cast({$field->sql} as text), 1, 7)",
            ReportFieldType::DateTime => LocalTime::monthSql($field->sql),
            default => $field->sql,
        };
    }

    private function aggregates(): string
    {
        $column = $this->measure ? "c_{$this->measure->key}" : null;

        return 'count(*) as total, '.($column ? "sum({$column}) as amount, count({$column}) as filled" : 'null as amount, 0 as filled');
    }

    private function value(int|string $total, int|float|string|null $amount, int|string $filled): int|float|null
    {
        return match ($this->function) {
            'count' => (int) $total,
            'sum' => ($amount ?? 0) + 0,
            'avg' => (int) $filled > 0 ? $amount / $filled : null,
        };
    }

    /**
     * @param  Collection<int, array{total: int, amount: mixed, filled: int}>  $parts
     * @return array<string, mixed>
     */
    private function merge(?string $key, string $label, Collection $parts): array
    {
        $total = $parts->sum('total');

        return ['key' => $key, 'label' => $label, 'count' => $total, 'value' => $this->value($total, $parts->sum('amount'), $parts->sum('filled')), 'parts' => $parts->all()];
    }

    /**
     * @param  array<string, mixed>  $group
     * @return array{key: ?string, label: string, count: int, value: int|float|null}
     */
    private function withoutParts(array $group): array
    {
        unset($group['parts']);

        return $group;
    }

    /** @param array<int|string, string> $names */
    private function groupLabel(string $key, array $names): string
    {
        return match (true) {
            $this->group->type === ReportFieldType::Option => $names[$key],
            $this->group->type->isDate() => CarbonImmutable::parse("{$key}-01")->translatedFormat('M Y'),
            default => $key,
        };
    }

    /**
     * Berurutan menurut waktu, dan bulan yang kosong tetap tampil.
     *
     * @param  Collection<int, array<string, mixed>>  $groups
     * @return list<array{key: ?string, label: string, count: int, value: int|float|null}>
     */
    private function months(Collection $groups): array
    {
        $known = $groups->where('key', '!=', self::NONE)->keyBy('key');
        $months = $known->keys();

        if ($this->dates && $this->group === $this->dateField) {
            $months->push(substr($this->dates[0], 0, 7), CarbonImmutable::parse($this->dates[1])->subDay()->format('Y-m'));
        }

        $months = $months->sort()->values();
        $list = $months->all();

        if ($months->isNotEmpty()) {
            $list = [];
            for ($month = $months->first(); $month <= $months->last() && count($list) <= self::MAX_MONTHS; $month = LocalTime::nextMonth($month)) {
                $list[] = $month;
            }
            // Salah ketik tahun (misalnya 2206) tidak boleh membuat ribuan baris kosong.
            $list = count($list) > self::MAX_MONTHS ? $months->unique()->all() : $list;
        }

        return collect($list)
            ->map(fn (string $month): array => $known->get($month) ?? $this->merge($month, $this->groupLabel($month, []), collect()))
            ->concat($groups->where('key', self::NONE))
            ->map($this->withoutParts(...))->values()->all();
    }

    private function lower(string $text): string
    {
        return mb_strtolower($text);
    }
}
