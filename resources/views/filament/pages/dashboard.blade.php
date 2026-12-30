@php
    use App\Filament\Resources\Contacts\ContactResource;
    use App\Filament\Resources\Deals\DealResource;
    use App\Support\Rupiah;

    $count = fn (int $value): string => number_format($value, 0, ',', '.');
    $share = fn (int $value, int $max): string => $max > 0 ? round($value / $max * 100, 2).'%' : '0%';
    $percent = fn (int $value, int $target): string => $target > 0 ? floor($value / $target * 100).'%' : '–';
    $stageMax = max([0, ...array_column($report['stages'], 'value')]);
    $trendMax = max(array_column($report['trend'], 'value'));
@endphp

<x-filament-panels::page>
    @include('partials.report-style')

    <div class="db">
        @includeWhen($steps, 'filament.getting-started')

        @if ($isNew && ! $steps)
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
                    @if ($report['target'] > 0)
                        <div class="db-meter" aria-hidden="true"><i style="width: {{ $share(min($report['won']['value'], $report['target']), $report['target']) }}"></i></div>
                        <div class="db-note"><a href="{{ $targetUrl }}">{{ $percent($report['won']['value'], $report['target']) }} dari target {{ Rupiah::format($report['target']) }}</a></div>
                    @endif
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
                    <div class="db-trend" style="grid-template-columns: repeat({{ count($report['trend']) }}, 1fr)">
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
                            <thead><tr><th scope="col">Nama</th><th scope="col">Nilai menang</th>@if ($report['target'] > 0)<th scope="col">Dari target</th>@endif<th scope="col">Menang</th><th scope="col">Gagal</th><th scope="col">Tingkat menang</th><th scope="col">Nilai berjalan</th><th scope="col">Follow-up terlambat</th></tr></thead>
                            <tbody>
                                @foreach ($report['team'] as $person)
                                    <tr>
                                        <th scope="row">{{ $person['name'] }}</th>
                                        <td>{{ Rupiah::format($person['won']['value']) }}</td>
                                        @if ($report['target'] > 0)
                                            <td>{{ $percent($person['won']['value'], $person['target']) }}</td>
                                        @endif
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
