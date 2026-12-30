<?php

namespace App\Support;

use App\Models\Contact;
use App\Models\IgnoredDuplicate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/** Mencari kontak yang kemungkinan orang yang sama. */
class DuplicateContacts
{
    private const RULES = [
        'Nomor telepon sama' => 'phone',
        'Email sama' => 'lower(trim(email))',
        'Nama sama' => 'lower(trim(name))',
    ];

    /** @return Collection<int, array{reasons: list<string>, contacts: EloquentCollection<int, Contact>}> yang paling pasti lebih dulu */
    public static function groups(): Collection
    {
        $groups = [];

        foreach (self::RULES as $reason => $sql) {
            foreach (self::matches($sql) as $ids) {
                $groups[self::fingerprint($ids)] ??= ['reasons' => [], 'ids' => $ids];
                $groups[self::fingerprint($ids)]['reasons'][] = $reason;
            }
        }

        $groups = collect($groups)->except(IgnoredDuplicate::pluck('fingerprint'));
        $contacts = Contact::with(['company', 'owner'])->withCount(['deals', 'activities'])
            ->whereIn('id', $groups->pluck('ids')->flatten()->unique())->get()->keyBy('id');

        return $groups->map(fn (array $group): array => [
            'reasons' => $group['reasons'],
            'contacts' => $contacts->only($group['ids'])->sortBy('id')->values(),
        ])->values();
    }

    /** Kelompok ini tidak ditampilkan lagi, kecuali ada kontak lain yang ikut mirip. */
    public static function ignore(Collection $contacts): void
    {
        IgnoredDuplicate::firstOrCreate(['fingerprint' => self::fingerprint($contacts->pluck('id')->all())]);
    }

    /** @return list<list<int>> id kontak yang nilainya sama, terurut */
    private static function matches(string $sql): array
    {
        $filled = fn (): Builder => Contact::query()->whereRaw("nullif({$sql}, '') is not null");
        $repeated = $filled()->selectRaw($sql)->groupByRaw($sql)->havingRaw('count(*) > 1');

        return $filled()->whereRaw("{$sql} in ({$repeated->toRawSql()})")->orderBy('id')->toBase()
            ->selectRaw("id, {$sql} as same")->get()
            ->groupBy('same')
            ->map(fn (Collection $rows): array => $rows->pluck('id')->map(intval(...))->all())
            ->values()->all();
    }

    /** @param list<int> $ids */
    private static function fingerprint(array $ids): string
    {
        sort($ids);

        return sha1(implode('-', $ids));
    }
}
