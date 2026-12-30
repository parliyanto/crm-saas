@php
    use App\Support\Rupiah;

    $count = fn (int $value): string => number_format($value, 0, ',', '.');
    $percent = fn (int $value, int $target): string => $target > 0 ? $count((int) floor($value / $target * 100)).'%' : '–';
    $width = fn (int $value, int $target): string => ($target > 0 ? round(min($value, $target) / $target * 100, 2) : 0).'%';
    $money = fn (int $value): string => $value > 0 ? Rupiah::format($value) : '–';
    $isPast = $forecast['isPast'];
@endphp

<x-filament-panels::page>
    @include('partials.report-style')

    <div class="db">
        <div class="db-filters">
            <x-filament::input.wrapper>
                <x-filament::input.select wire:model.live="month" aria-label="Bulan">
                    @foreach ($months as $value => $name)
                        <option value="{{ $value }}">{{ $name }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
        </div>

        <div class="db-body" wire:loading.class="db-busy" wire:target="month">
            <div class="db-tiles">
                <div class="db-card">
                    <div class="db-label">Target {{ $monthName }}</div>
                    @if ($forecast['target'] > 0)
                        <div class="db-value">{{ Rupiah::format($forecast['target']) }}</div>
                        <div class="db-note">
                            {{ $forecast['won'] >= $forecast['target'] ? 'Sudah tercapai' : 'Kurang '.Rupiah::format($forecast['target'] - $forecast['won']) }}{{ $daysLeft !== null && $forecast['won'] < $forecast['target'] ? ($daysLeft > 0 ? ", {$daysLeft} hari lagi" : ', hari terakhir') : '' }}
                        </div>
                    @else
                        <div class="db-value">Belum diisi</div>
                        <div class="db-note">{{ $canSet ? 'Isi lewat tombol "Atur target".' : 'Diisi oleh manajer atau admin.' }}</div>
                    @endif
                </div>
                <div class="db-card">
                    <div class="db-label">Sudah menang</div>
                    <div class="db-value">{{ Rupiah::format($forecast['won']) }}</div>
                    @if ($forecast['target'] > 0)
                        <div class="db-meter" aria-hidden="true"><i style="width: {{ $width($forecast['won'], $forecast['target']) }}"></i></div>
                        <div class="db-note">{{ $percent($forecast['won'], $forecast['target']) }} dari target</div>
                    @endif
                </div>
                @unless ($isPast)
                    <div class="db-card">
                        <div class="db-label">Perkiraan dari deal berjalan</div>
                        <div class="db-value">{{ Rupiah::format($forecast['weighted']) }}</div>
                        <div class="db-note">{{ $count($forecast['deals']) }} deal, {{ Rupiah::format($forecast['value']) }} kalau semuanya jadi</div>
                    </div>
                    <div class="db-card">
                        <div class="db-label">Perkiraan omzet {{ $monthName }}</div>
                        <div class="db-value">{{ Rupiah::format($forecast['projection']) }}</div>
                        <div class="db-note">Menang + perkiraan{{ $forecast['target'] > 0 ? ', '.$percent($forecast['projection'], $forecast['target']).' dari target' : '' }}</div>
                    </div>
                @endunless
            </div>

            @unless ($isPast)
                <div class="db-note">
                    Perkiraan dihitung dari nilai deal dikali peluang menang tahapnya, menurut tanggal "Perkiraan closing".
                    @if ($forecast['undated'] > 0 || $forecast['passed'] > 0)
                        Belum ikut dihitung:
                        @if ($forecast['undated'] > 0)<a href="{{ $undatedUrl }}">{{ $count($forecast['undated']) }} deal tanpa tanggal</a>@endif
                        @if ($forecast['undated'] > 0 && $forecast['passed'] > 0) dan @endif
                        @if ($forecast['passed'] > 0)<a href="{{ $passedUrl }}">{{ $count($forecast['passed']) }} deal yang tanggalnya sudah lewat dari bulan sebelumnya</a>@endif.
                    @endif
                </div>
            @endunless

            @if ($forecast['team'])
                <section class="db-card">
                    <div class="db-head"><h2>Per orang</h2><span class="db-note">{{ $monthName }}</span></div>
                    <div class="db-scroll">
                        <table>
                            <thead><tr><th scope="col">Nama</th><th scope="col">Target</th><th scope="col">Sudah menang</th><th scope="col">Dari target</th>@unless ($isPast)<th scope="col">Perkiraan deal berjalan</th><th scope="col">Perkiraan omzet</th>@endunless</tr></thead>
                            <tbody>
                                @foreach ($forecast['team'] as $person)
                                    <tr>
                                        <th scope="row">{{ $person['name'] }}</th>
                                        <td>{{ $money($person['target']) }}</td>
                                        <td>{{ Rupiah::format($person['won']) }}</td>
                                        <td>{{ $percent($person['won'], $person['target']) }}</td>
                                        @unless ($isPast)
                                            <td>{{ Rupiah::format($person['weighted']) }}</td>
                                            <td>{{ Rupiah::format($person['projection']) }}</td>
                                        @endunless
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif

            @if (! $isPast && $forecast['deals'] > 0)
                <section class="db-card">
                    <div class="db-head"><h2>Deal yang diperkirakan closing {{ $monthName }}</h2><span class="db-note">{{ $forecast['deals'] > count($forecast['list']) ? count($forecast['list']).' terbesar dari '.$count($forecast['deals']) : 'Nilai terbesar di atas' }}</span></div>
                    <div class="db-scroll">
                        <table>
                            <thead><tr><th scope="col">Deal</th><th scope="col">Closing</th><th scope="col">Tahap</th><th scope="col">Nilai</th><th scope="col">Perkiraan</th></tr></thead>
                            <tbody>
                                @foreach ($forecast['list'] as ['deal' => $deal, 'stage' => $stage, 'weighted' => $weighted])
                                    <tr>
                                        <th scope="row">
                                            <a href="{{ $dealUrl($deal) }}">{{ $deal->title }}</a>
                                            <div class="db-note">{{ collect([$deal->contact?->name, $canSet ? $deal->owner?->name : null])->filter()->join(' · ') }}</div>
                                        </th>
                                        <td @class(['db-late' => $deal->expected_close_date->lt(App\Support\LocalTime::today())])>{{ $deal->expected_close_date->translatedFormat('j M') }}</td>
                                        <td>{{ $stage }}, {{ $deal->stage->probability }}%</td>
                                        <td>{{ Rupiah::format($deal->value) }}</td>
                                        <td>{{ Rupiah::format($weighted) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif

            <section class="db-card">
                <div class="db-head"><h2>Perkiraan {{ count($forecast['outlook']) }} bulan, mulai bulan ini</h2></div>
                <div class="db-scroll">
                    <table>
                        <thead><tr><th scope="col">Bulan</th><th scope="col">Target</th><th scope="col">Sudah menang</th><th scope="col">Deal berjalan</th><th scope="col">Perkiraan deal berjalan</th><th scope="col">Perkiraan omzet</th><th scope="col">Dari target</th></tr></thead>
                        <tbody>
                            @foreach ($forecast['outlook'] as $row)
                                <tr>
                                    <th scope="row"><a href="?month={{ $row['month'] }}">{{ $row['name'] }}</a></th>
                                    <td>{{ $money($row['target']) }}</td>
                                    <td>{{ $money($row['won']) }}</td>
                                    <td>{{ $count($row['deals']) }}</td>
                                    <td>{{ $money($row['weighted']) }}</td>
                                    <td>{{ $money($row['projection']) }}</td>
                                    <td>{{ $percent($row['projection'], $row['target']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </div>
</x-filament-panels::page>
