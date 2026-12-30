@php
    use App\Filament\Resources\Deals\DealResource;
    use App\Support\Rupiah;
@endphp

<x-filament-panels::page>
    <style>
        .pl { --line: var(--gray-200); --col: var(--gray-100); --card: #fff; --text: var(--gray-950); --muted: var(--gray-600); }
        .dark .pl { --line: var(--gray-700); --col: var(--gray-900); --card: var(--gray-800); --text: #fff; --muted: var(--gray-400); }
        .pl { color: var(--text); min-width: 0; }
        .pl-filters { display: flex; flex-wrap: wrap; gap: .75rem; margin-bottom: 1rem; }
        .pl-filters > * { flex: 0 1 16rem; }
        .pl-board { display: flex; gap: .75rem; align-items: stretch; overflow-x: auto; padding-bottom: 1rem; }
        .pl-col { flex: 1 0 15.5rem; max-width: 22rem; display: flex; flex-direction: column; background: var(--col); border: 1px solid var(--line); border-radius: .75rem; }
        .pl-head { padding: .75rem .875rem .5rem; }
        .pl-name { display: flex; justify-content: space-between; align-items: center; gap: .5rem; margin: 0; font-size: .875rem; font-weight: 600; }
        .pl-sum { font-size: .8125rem; color: var(--muted); font-variant-numeric: tabular-nums; }
        .pl-list { flex: 1; min-height: 8rem; padding: .25rem .5rem .75rem; display: flex; flex-direction: column; gap: .5rem; }
        .pl-card { display: block; padding: .75rem; background: var(--card); border: 1px solid var(--line); border-radius: .5rem; cursor: grab; user-select: none; }
        .pl-card:hover { border-color: var(--primary-500); }
        .pl-card:focus-visible { outline: 2px solid var(--primary-500); outline-offset: 1px; }
        .pl-title { font-size: .875rem; font-weight: 500; line-height: 1.35; overflow-wrap: anywhere; }
        .pl-value { margin-top: .25rem; font-size: .875rem; font-weight: 600; font-variant-numeric: tabular-nums; }
        .pl-meta { margin-top: .375rem; font-size: .75rem; line-height: 1.45; color: var(--muted); overflow-wrap: anywhere; }
        .pl-late { color: var(--danger-600); font-weight: 600; }
        .dark .pl-late { color: var(--danger-400); }
        .pl-more { padding: 0 .875rem .75rem; font-size: .75rem; color: var(--muted); }
        .pl-ghost { opacity: .4; }
    </style>

    <div class="pl">
        <div class="pl-filters">
            @if ($pipelines)
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="pipeline" aria-label="Pipeline">
                        @foreach ($pipelines as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            @endif

            <x-filament::input.wrapper>
                <x-filament::input type="search" wire:model.live.debounce.400ms="search" placeholder="Cari deal, kontak, perusahaan" aria-label="Cari deal" />
            </x-filament::input.wrapper>

            @if ($owners)
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="owner" aria-label="Penanggung jawab">
                        <option value="">Semua penanggung jawab</option>
                        @foreach ($owners as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            @endif
        </div>

        <div class="pl-board">
            @foreach ($columns as $column)
                <section class="pl-col" wire:key="stage-{{ $column['stage']->id }}" aria-label="{{ $column['stage']->name }}">
                    <header class="pl-head">
                        <h2 class="pl-name">
                            {{ $column['stage']->name }}
                            <x-filament::badge :color="$column['stage']->type->getColor()" size="sm">{{ $column['count'] }}</x-filament::badge>
                        </h2>
                        <div class="pl-sum">{{ Rupiah::format($column['value']) }}</div>
                    </header>

                    <div
                        class="pl-list"
                        data-stage="{{ $column['stage']->id }}"
                        x-data
                        x-init="
                            window.Sortable.create($el, {
                                group: 'pipeline',
                                draggable: '.pl-card',
                                ghostClass: 'pl-ghost',
                                animation: 150,
                                delay: 150,
                                delayOnTouchOnly: true,
                                onEnd: ({ item, from, to, oldDraggableIndex, newDraggableIndex }) => {
                                    if (from === to && oldDraggableIndex === newDraggableIndex) return
                                    const id = (el) => (el?.matches?.('.pl-card') ? Number(el.dataset.deal) : null)
                                    $wire.moveDeal(id(item), Number(to.dataset.stage), id(item.previousElementSibling), id(item.nextElementSibling))
                                },
                            })
                        "
                    >
                        @foreach ($column['deals'] as $deal)
                            <a class="pl-card" wire:key="deal-{{ $deal->id }}" data-deal="{{ $deal->id }}" href="{{ DealResource::getUrl('edit', ['record' => $deal]) }}">
                                <div class="pl-title">{{ $deal->title }}</div>
                                <div class="pl-value">{{ Rupiah::format($deal->value) }}</div>
                                <div class="pl-meta">
                                    @if ($who = collect([$deal->contact?->name, $deal->company?->name])->filter()->join(' · '))
                                        <div>{{ $who }}</div>
                                    @endif
                                    @if ($owners && $deal->owner)
                                        <div>{{ $deal->owner->name }}</div>
                                    @endif
                                    @if ($next = $deal->nextActivity)
                                        <div @class(['pl-late' => $next->isOverdue()])>
                                            {{ $next->isOverdue() ? 'Terlambat follow-up' : 'Follow-up' }}
                                            {{ $next->due_at->timezone(config('crm.timezone'))->translatedFormat('j M, H.i') }}
                                        </div>
                                    @endif
                                    @if ($deal->expected_close_date && ! $deal->closed_at)
                                        <div>Closing {{ $deal->expected_close_date->translatedFormat('j M Y') }}</div>
                                    @endif
                                </div>
                            </a>
                        @endforeach
                    </div>

                    @if ($column['count'] > $column['deals']->count())
                        <div class="pl-more">{{ $column['count'] - $column['deals']->count() }} deal lainnya ada di Daftar deal.</div>
                    @endif
                </section>
            @endforeach
        </div>
    </div>
</x-filament-panels::page>
