<?php

namespace App\Support\Broadcasts;

use App\Enums\LeadSource;
use App\Enums\RecipientStatus;
use App\Filament\Support\Fields;
use App\Models\BroadcastOptOut;
use App\Models\BroadcastRecipient;
use App\Models\Contact;
use App\Models\Stage;
use App\Models\Tag;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/** Kontak yang dipilih untuk sebuah broadcast, dikurangi yang tidak bisa atau tidak boleh dikirimi. */
readonly class Audience
{
    /** @var array{tags: list<int>, without_tags: list<int>, sources: list<string>, owners: list<int>, stages: list<int>, quiet_days: int} */
    public array $filters;

    /** @param array<string, mixed> $filters */
    public function __construct(array $filters)
    {
        $ids = fn (string $key): array => array_values(array_map(intval(...), Arr::wrap($filters[$key] ?? [])));

        $this->filters = [
            'tags' => $ids('tags'),
            'without_tags' => $ids('without_tags'),
            'sources' => array_values(array_map(fn (LeadSource|string $source): string => $source instanceof LeadSource ? $source->value : $source, Arr::wrap($filters['sources'] ?? []))),
            'owners' => $ids('owners'),
            'stages' => $ids('stages'),
            'quiet_days' => max(0, (int) ($filters['quiet_days'] ?? 0)),
        ];
    }

    /** @return Collection<int, string> id kontak => nomor, satu untuk tiap nomor */
    public function people(): Collection
    {
        return $this->reachable()->groupBy('phone')->orderByRaw('min(id)')->selectRaw('min(id) as contact_id, phone')->toBase()->pluck('phone', 'contact_id');
    }

    public function example(): ?Contact
    {
        return $this->reachable()->with(['company', 'owner'])->orderBy('id')->first();
    }

    /** @return array{total: int, without_phone: int, opted_out: int, recent: int, duplicate: int} */
    public function summary(): array
    {
        $matching = $this->matching()->count();
        $withPhone = $this->withPhone()->count();
        $willing = $this->willing()->count();
        $reachable = $this->reachable()->count();
        $total = $this->reachable()->distinct()->count('phone');

        return [
            'total' => $total,
            'without_phone' => $matching - $withPhone,
            'opted_out' => $withPhone - $willing,
            'recent' => $willing - $reachable,
            'duplicate' => $reachable - $total,
        ];
    }

    /** @return list<string> untuk ditampilkan di halaman hasil */
    public function describe(): array
    {
        $names = fn (array $all, array $keys): string => collect($keys)->map(fn (int|string $key): string => $all[$key] ?? '(sudah dihapus)')->unique()->join(', ', ' atau ');
        $tags = $this->filters['tags'] || $this->filters['without_tags'] ? Tag::pluck('name', 'id')->all() : [];

        return array_values(array_filter([
            $this->filters['tags'] ? 'Punya tag '.$names($tags, $this->filters['tags']) : null,
            $this->filters['without_tags'] ? 'Tanpa tag '.$names($tags, $this->filters['without_tags']) : null,
            $this->filters['sources'] ? 'Sumber '.collect($this->filters['sources'])->map(fn (string $source): ?string => LeadSource::tryFrom($source)?->getLabel())->filter()->join(', ', ' atau ') : null,
            $this->filters['owners'] ? 'Ditangani '.$names(Fields::members(), $this->filters['owners']) : null,
            $this->filters['stages'] ? 'Punya deal di tahap '.$names(Stage::labels(), $this->filters['stages']) : null,
        ])) ?: ['Semua kontak'];
    }

    /** @return Builder<Contact> */
    private function matching(): Builder
    {
        $filters = $this->filters;

        return Contact::query()
            ->when($filters['tags'], fn (Builder $query, array $ids) => $query->whereHas('tags', fn (Builder $query) => $query->whereIn('tags.id', $ids)))
            ->when($filters['without_tags'], fn (Builder $query, array $ids) => $query->whereDoesntHave('tags', fn (Builder $query) => $query->whereIn('tags.id', $ids)))
            ->when($filters['sources'], fn (Builder $query, array $sources) => $query->whereIn('source', $sources))
            ->when($filters['owners'], fn (Builder $query, array $ids) => $query->whereIn('owner_id', $ids))
            ->when($filters['stages'], fn (Builder $query, array $ids) => $query->whereHas('deals', fn (Builder $query) => $query->whereIn('stage_id', $ids)));
    }

    /** Nomor tanpa kode negara yang jelas tidak bisa dikirimi. */
    private function withPhone(): Builder
    {
        return $this->matching()->whereLike('phone', '+________%');
    }

    private function willing(): Builder
    {
        return $this->withPhone()->whereNotIn('phone', BroadcastOptOut::select('phone'));
    }

    /** Yang masih menunggu di broadcast lain juga dianggap baru dikirimi, supaya dua broadcast tidak datang berturut-turut. */
    private function reachable(): Builder
    {
        $days = $this->filters['quiet_days'];

        return $this->willing()->when($days > 0, fn (Builder $query) => $query->whereNotIn('phone', BroadcastRecipient::select('phone')
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query->whereIn('status', RecipientStatus::SENT)->where('sent_at', '>=', now()->subDays($days)))
                ->orWhere(fn (Builder $query) => $query->whereIn('status', RecipientStatus::WAITING)->whereHas('broadcast', fn (Builder $query) => $query->open())))));
    }
}
