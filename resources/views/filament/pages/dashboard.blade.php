@php
    use App\Filament\Resources\Contacts\ContactResource;
    use App\Filament\Resources\Deals\DealResource;
    use App\Support\Rupiah;

    $count = fn (int $value): string => number_format($value, 0, ',', '.');
    $share = fn (int $value, int $max): string => $max > 0 ? round($value / $max * 100, 2).'%' : '0%';
    $stageMax = max([0, ...array_column($report['stages'], 'value')]);
    $trendMax = max(array_column($report['trend'], 'value'));
@endphp

<x-filament-panels::page>
    <style>
        .db { --line: var(--gray-200); --card: #fff; --text: var(--gray-950); --muted: var(--gray-600); --bar: var(--primary-600); --danger: var(--danger-600); color: var(--text); min-width: 0; }
        .dark .db { --line: var(--gray-700); --card: var(--gray-900); --text: #fff; --muted: var(--gray-400); --danger: var(--danger-400); }
        .db a { color: inherit; }
        .db a:hover { text-decoration: underline; }
        .db .db-note a, .db a.db-note { text-decoration: underline; text-underline-offset: 3px; text-decoration-color: color-mix(in srgb, currentColor 40%, transparent); }
        .db .db-note a:hover, .db a.db-note:hover { color: var(--text); text-decoration-color: currentColor; }
        .db a:focus-visible, .db-col:focus-visible { outline: 2px solid var(--bar); outline-offset: 2px; border-radius: .25rem; }
        .db-filters { display: flex; flex-wrap: wrap; gap: .75rem; margin-bottom: 1rem; }
        .db-filters > * { flex: 0 1 14rem; }
        .db-body { display: grid; gap: 1rem; transition: opacity .15s; }
        .db-busy { opacity: .55; }
        .db-tiles { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 14rem), 1fr)); gap: 1rem; }
        .db-pair { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 24rem), 1fr)); gap: 1rem; }
        .db-card { background: var(--card); border: 1px solid var(--line); border-radius: .75rem; padding: 1.125rem 1.25rem; min-width: 0; }
        .db-label, .db-note { font-size: .8125rem; color: var(--muted); }
        .db-value { margin: .25rem 0; font-size: 1.5rem; line-height: 1.3; font-weight: 600; overflow-wrap: anywhere; }
        .db-late { color: var(--danger); }
        .db-card h2 { margin: 0; font-size: .9375rem; font-weight: 600; }
        .db-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: baseline; gap: .25rem 1rem; margin-bottom: 1rem; }
        .db-stages { display: grid; gap: .875rem; }
        .db-row { display: flex; justify-content: space-between; gap: 1rem; font-size: .875rem; }
        .db-row > :first-child { overflow-wrap: anywhere; }
        .db-row > :last-child { white-space: nowrap; font-variant-numeric: tabular-nums; }
        .db-hbar { height: .625rem; margin-top: .3rem; background: var(--bar); border-radius: 0 4px 4px 0; min-width: 2px; }
        .db-hbar-none { visibility: hidden; }
        .db-trend { display: grid; grid-template-columns: repeat({{ count($report['trend']) }}, 1fr); }
        .db-col { position: relative; text-align: center; font-size: .75rem; }
        .db-plot { height: 10rem; display: flex; flex-direction: column; justify-content: flex-end; align-items: center; gap: .25rem; border-bottom: 1px solid var(--line); }
        .db-plot i { display: block; flex-shrink: 0; width: 1.5rem; background: var(--bar); border-radius: 4px 4px 0 0; }
        .db-col:hover i, .db-col:focus i { filter: brightness(1.12); }
        .db-month { padding-top: .375rem; font-weight: 500; }
        .db-tip { position: absolute; z-index: 5; bottom: calc(100% - 1rem); left: 50%; translate: -50% 0; padding: .375rem .625rem; white-space: nowrap; background: var(--gray-950); color: #fff; border-radius: .375rem; visibility: hidden; pointer-events: none; }
        .dark .db-tip { background: var(--gray-700); }
        .db-tip b { display: block; font-weight: 600; }
        .db-col:hover .db-tip, .db-col:focus .db-tip { visibility: visible; }
        .db-col:first-child .db-tip { left: 0; translate: none; }
        .db-col:last-child .db-tip { left: auto; right: 0; translate: none; }
        .db-scroll { overflow-x: auto; margin: 0 -1.25rem -1.125rem; }
        .db table { width: 100%; border-collapse: collapse; font-size: .875rem; }
        .db th, .db td { padding: .625rem .5rem; border-top: 1px solid var(--line); text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .db th { font-size: .8125rem; font-weight: 500; color: var(--muted); white-space: normal; vertical-align: bottom; }
        .db th:first-child { text-align: left; padding-left: 1.25rem; }
        .db :is(th, td):last-child { padding-right: 1.25rem; }
        .db tbody th { font-size: .875rem; color: var(--text); min-width: 7rem; }
        .db-list > * { display: flex; flex-wrap: wrap; justify-content: space-between; gap: .125rem 1rem; padding: .625rem 0; border-top: 1px solid var(--line); font-size: .875rem; }
        .db-list > :last-child { padding-bottom: 0; }
        .db-list > * > :first-child { flex: 1 1 14rem; min-width: 0; overflow-wrap: anywhere; }
        .db-start { padding: 2.5rem 1.25rem; text-align: center; }
        .db-start p { margin: .375rem 0 1.25rem; color: var(--muted); font-size: .875rem; }
        .db-start div { display: flex; flex-wrap: wrap; justify-content: center; gap: .75rem; }
    </style>

    <div class="db">
        @if ($isNew)
            <div class="db-card db-start">
                <h2>Belum ada deal</h2>
                <p>Angka penjualan muncul di sini setelah deal pertama dibuat.</p>
                <div>
                    <x-filament::button tag="a" :href="DealResource::getUrl('create')">Tambah deal</x-filament::button>
                    <x-filament::button tag="a" color="gray" :href="ContactResource::getUrl('import')">Impor kontak dari Excel</x-filament::button>
                </div>
            </div>
        @endif

        @if (! $isNew || $report['overdue'] > 0)
        <div class="db-filters">
            <x-filament::input.wrapper>
                <x-filament::input.select wire:model.live="period" aria-label="Periode">
                    @foreach ($periods as $option)
                        <option value="{{ $option->value }}">{{ $option->getLabel() }}</option>
                    @endforeach
                </x-filament::input.select>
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

        <div class="db-body" wire:loading.class="db-busy" wire:target="period, owner">
            <div class="db-tiles">
                <div class="db-card">
                    <div class="db-label">Menang {{ $periodName }}</div>
                    <div class="db-value">{{ Rupiah::format($report['won']['value']) }}</div>
                    <div class="db-note">{{ $count($report['won']['deals']) }} deal{{ $report['winRate'] === null ? '' : ", {$report['winRate']}% dari yang selesai" }}</div>
                </div>
                <div class="db-card">
                    <div class="db-label">Gagal {{ $periodName }}</div>
                    <div class="db-value">{{ Rupiah::format($report['lost']['value']) }}</div>
                    <div class="db-note">{{ $count($report['lost']['deals']) }} deal</div>
                </div>
                <div class="db-card">
                    <div class="db-label">Deal berjalan saat ini</div>
                    <div class="db-value">{{ Rupiah::format($report['open']['value']) }}</div>
                    <div class="db-note"><a href="{{ $pipelineUrl }}">{{ $count($report['open']['deals']) }} deal di pipeline</a></div>
                </div>
                <div class="db-card">
                    <div class="db-label">Follow-up terlambat</div>
                    <div @class(['db-value', 'db-late' => $report['overdue'] > 0])>{{ $count($report['overdue']) }}</div>
                    <div class="db-note"><a href="{{ $followUpUrl }}">{{ $count($report['laterToday']) }} lagi hari ini</a></div>
                </div>
            </div>

            <div class="db-pair">
                <section class="db-card">
                    <div class="db-head"><h2>Nilai deal menang per bulan</h2><span class="db-note">Bulan terakhir masih berjalan</span></div>
                    <div class="db-trend">
                        @foreach ($report['trend'] as $month)
                            <div class="db-col" tabindex="0" aria-label="{{ $month['month'] }}: {{ Rupiah::format($month['value']) }}, {{ $month['deals'] }} deal">
                                <div class="db-plot">
                                    <span>{{ Rupiah::short($month['value']) }}</span>
                                    <i style="height: calc((100% - 1.5rem) * {{ $trendMax > 0 ? round($month['value'] / $trendMax, 4) : 0 }})"></i>
                                </div>
                                <div class="db-month">{{ $month['month'] }}</div>
                                <div class="db-note">{{ $count($month['deals']) }} deal</div>
                                <div class="db-tip" aria-hidden="true"><b>{{ Rupiah::format($month['value']) }}</b>{{ $month['month'] }}, {{ $count($month['deals']) }} deal</div>
                            </div>
                        @endforeach
                    </div>
                </section>

                <section class="db-card">
                    <div class="db-head"><h2>Deal berjalan per tahap</h2></div>
                    <div class="db-stages">
                        @foreach ($report['stages'] as $stage)
                            <div>
                                <div class="db-row">
                                    <span>{{ $stage['name'] }} <span class="db-note">{{ $count($stage['deals']) }} deal</span></span>
                                    <span>{{ Rupiah::format($stage['value']) }}</span>
                                </div>
                                <div @class(['db-hbar', 'db-hbar-none' => $stage['value'] === 0]) style="width: {{ $share($stage['value'], $stageMax) }}"></div>
                            </div>
                        @endforeach
                    </div>
                </section>
            </div>

            @if ($report['team'] !== null)
                <section class="db-card">
                    <div class="db-head"><h2>Performa tim</h2><span class="db-note">Menang dan gagal: {{ $periodName }}. Berjalan dan terlambat: saat ini.</span></div>
                    <div class="db-scroll">
                        <table>
                            <thead><tr><th scope="col">Nama</th><th scope="col">Nilai menang</th><th scope="col">Menang</th><th scope="col">Gagal</th><th scope="col">Tingkat menang</th><th scope="col">Nilai berjalan</th><th scope="col">Follow-up terlambat</th></tr></thead>
                            <tbody>
                                @foreach ($report['team'] as $person)
                                    <tr>
                                        <th scope="row">{{ $person['name'] }}</th>
                                        <td>{{ Rupiah::format($person['won']['value']) }}</td>
                                        <td>{{ $count($person['won']['deals']) }}</td>
                                        <td>{{ $count($person['lost']['deals']) }}</td>
                                        <td>{{ $person['winRate'] === null ? '–' : $person['winRate'].'%' }}</td>
                                        <td>{{ Rupiah::format($person['open']['value']) }}</td>
                                        <td @class(['db-late' => $person['overdue'] > 0])>{{ $count($person['overdue']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif

            @if ($overdue->isNotEmpty())
                <section class="db-card">
                    <div class="db-head">
                        <h2>Follow-up yang paling lama terlambat</h2>
                        <a class="db-note" href="{{ $followUpUrl }}">Lihat semua</a>
                    </div>
                    <div class="db-list">
                        @foreach ($overdue as ['activity' => $activity, 'url' => $url])
                            <div>
                                <div>
                                    @if ($url)
                                        <a href="{{ $url }}">{{ $activity->title }}</a>
                                    @else
                                        {{ $activity->title }}
                                    @endif
                                    <div class="db-note">{{ collect([$activity->contact?->name, $activity->deal?->title, $owners ? $activity->owner?->name : null])->filter()->join(' · ') }}</div>
                                </div>
                                <div class="db-late">{{ $activity->due_at->timezone(config('crm.timezone'))->translatedFormat('j M Y, H.i') }}</div>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif
        </div>
        @endif
    </div>
</x-filament-panels::page>
