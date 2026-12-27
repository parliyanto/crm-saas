@php
    use App\Enums\ReportFieldType;
    use App\Support\Rupiah;

    $count = fn (int $value): string => number_format($value, 0, ',', '.');
    $isCount = $result->function === 'count';
    $isMoney = ! $isCount && $result->measure->type === ReportFieldType::Money;
    $hasShare = $result->function !== 'avg' && $total['value'] > 0 && ! collect($groups)->contains(fn (array $group): bool => $group['value'] < 0);
    $share = fn ($value): string => number_format($value / $total['value'] * 100, 1, ',', '.').'%';
    $short = fn ($value): string => $value === null ? '–' : ($isMoney ? Rupiah::short((int) round($value)) : $result->format($value));
    $size = fn ($value): float => $max > 0 ? round(($value ?? 0) / $max, 4) : 0;
    $source = mb_strtolower($result->source->getLabel());
@endphp

<x-filament-panels::page>
    @include('partials.report-style')
    <style>
        .rp-open { text-align: left; cursor: pointer; overflow-wrap: anywhere; white-space: normal; }
        .rp-open:hover, .rp-open[aria-pressed=true] { text-decoration: underline; text-underline-offset: 3px; }
        .rp-open:focus-visible { outline: 2px solid var(--bar); outline-offset: 2px; border-radius: .25rem; }
        .rp-list :is(th, td) { text-align: left; }
        .rp-list td { white-space: normal; min-width: 7rem; overflow-wrap: anywhere; }
        .rp-list .rp-number { text-align: right; white-space: nowrap; }
        /* Ruang di atas supaya keterangan batang tidak terpotong oleh kotak gulir. */
        .rp-wide { overflow-x: auto; padding-top: 2rem; margin-top: -2rem; }
        .rp-wide .db-trend { min-width: calc(var(--columns) * 2.75rem); }
        .rp-warn { border-left: 3px solid var(--warning-500); }
    </style>

    <div class="db">
        <div class="db-filters">
            <x-filament::input.wrapper>
                <x-filament::input.select wire:model.live="range" aria-label="Rentang waktu">
                    <option value="">{{ $saved->getLabel() }} (bawaan)</option>
                    @foreach ($ranges as $option)
                        @if ($option !== $saved) <option value="{{ $option->value }}">{{ $option->getLabel() }}</option> @endif
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
        </div>

        <div class="db-body" wire:loading.class="db-busy" wire:target="range, showGroup">
            @if ($result->missing)
                <div class="db-card rp-warn" role="alert">
                    Ada kolom yang dipakai laporan ini tetapi sudah dihapus atau disembunyikan, jadi bagian ini dilewati: {{ implode(', ', $result->missing) }}. Angkanya bisa berbeda dari sebelumnya.
                    {{ $canEdit ? 'Tekan "Ubah" untuk memperbaikinya.' : '' }}
                </div>
            @endif

            <div class="db-tiles">
                <div class="db-card">
                    <div class="db-label">{{ $result->measureLabel() }}</div>
                    <div class="db-value">{{ $result->format($total['value']) }}</div>
                    <div class="db-note">{{ $isCount ? '' : 'Dari '.$count($total['count'])." {$source}. " }}{{ $period }}</div>
                </div>
            </div>

            @if ($total['count'] === 0)
                <div class="db-card db-start">
                    <h2>Belum ada data yang cocok</h2>
                    <p>Pilih rentang waktu lain atau longgarkan saringannya.</p>
                </div>
            @else
                @if ($groups)
                    <div @class(['db-pair' => $hasChart && ! $isTime, 'db-body' => ! $hasChart || $isTime])>
                        @if ($hasChart)
                            <section class="db-card">
                                <div class="db-head">
                                    <h2>{{ $result->measureLabel() }} menurut {{ mb_strtolower($result->group->label) }}</h2>
                                    @if (! $isTime && count($groups) > count($bars)) <span class="db-note">{{ count($bars) }} teratas</span> @endif
                                    @if ($isTime && count($groups) > count($bars)) <span class="db-note">{{ count($bars) }} bulan terakhir</span> @endif
                                </div>
                                @if ($isTime)
                                    <div class="rp-wide" style="--columns: {{ count($bars) }}" x-data x-init="$el.scrollLeft = $el.scrollWidth">
                                        <div class="db-trend" style="grid-template-columns: repeat({{ count($bars) }}, 1fr)">
                                            @foreach ($bars as $bar)
                                                <div class="db-col" tabindex="0" aria-label="{{ $bar['label'] }}: {{ $result->format($bar['value']) }}">
                                                    <div class="db-plot">
                                                        <span>{{ $short($bar['value']) }}</span>
                                                        <i style="height: calc((100% - 1.5rem) * {{ $size($bar['value']) }})"></i>
                                                    </div>
                                                    <div class="db-month">{{ $bar['label'] }}</div>
                                                    <div class="db-tip" aria-hidden="true"><b>{{ $result->format($bar['value']) }}</b>{{ $bar['label'] }}, {{ $count($bar['count']) }} {{ $source }}</div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                @else
                                    <div class="db-stages">
                                        @foreach ($bars as $bar)
                                            <div>
                                                <div class="db-row"><span>{{ $bar['label'] }}</span><span>{{ $result->format($bar['value']) }}</span></div>
                                                <div @class(['db-hbar', 'db-hbar-none' => ! $bar['value']]) style="width: {{ $size($bar['value']) * 100 }}%"></div>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            </section>
                        @endif

                        <section class="db-card">
                            <div class="db-head"><h2>Rekap</h2><span class="db-note">Tekan salah satu untuk melihat datanya</span></div>
                            <div class="db-scroll">
                                <table>
                                    <thead><tr>
                                        <th scope="col">{{ $result->group->label }}</th>
                                        <th scope="col">Jumlah {{ $source }}</th>
                                        @unless ($isCount)<th scope="col">{{ $result->measureLabel() }}</th>@endunless
                                        @if ($hasShare)<th scope="col">Bagian</th>@endif
                                    </tr></thead>
                                    <tbody>
                                        @foreach ($groups as $group)
                                            <tr>
                                                <th scope="row">
                                                    @if ($group['key'] !== null && $group['count'] > 0)
                                                        <button type="button" class="rp-open" wire:click="showGroup(@js($group['key']))" x-on:click="document.getElementById('data').scrollIntoView({ behavior: 'smooth', block: 'nearest' })" aria-pressed="{{ $opened && $opened['key'] === $group['key'] ? 'true' : 'false' }}">{{ $group['label'] }}</button>
                                                    @else
                                                        {{ $group['label'] }}
                                                    @endif
                                                </th>
                                                <td>{{ $count($group['count']) }}</td>
                                                @unless ($isCount)<td>{{ $result->format($group['value']) }}</td>@endunless
                                                @if ($hasShare)<td>{{ $share($group['value']) }}</td>@endif
                                            </tr>
                                        @endforeach
                                    </tbody>
                                    <tfoot><tr>
                                        <th scope="row">Semua</th>
                                        <td>{{ $count($total['count']) }}</td>
                                        @unless ($isCount)<td>{{ $result->format($total['value']) }}</td>@endunless
                                        @if ($hasShare)<td>100%</td>@endif
                                    </tr></tfoot>
                                </table>
                            </div>
                        </section>
                    </div>
                @endif

                <section class="db-card" id="data">
                    <div class="db-head">
                        <h2>Daftar {{ $source }}{{ $opened ? ": {$opened['label']}" : '' }}</h2>
                        <span class="db-note">
                            {{ $recordCount > $records->count() ? $records->count().' terbaru dari '.$count($recordCount).'. Semuanya ada di Excel.' : $count($recordCount).' data' }}
                            @if ($opened) <button type="button" class="rp-open" style="text-decoration: underline" wire:click="showGroup(null)">Tampilkan semua</button> @endif
                        </span>
                    </div>
                    <div class="db-scroll rp-list">
                        <table>
                            <thead><tr>
                                @foreach ($result->columns as $field)
                                    <th scope="col" @class(['rp-number' => $field->type->isNumeric()])>{{ $field->label }}</th>
                                @endforeach
                            </tr></thead>
                            <tbody>
                                @foreach ($records as $record)
                                    <tr wire:key="data-{{ $record['id'] }}">
                                        @foreach ($record['texts'] as $index => $text)
                                            @if ($index === 0)
                                                <th scope="row"><a href="{{ $result->source->recordUrl($record['id']) }}">{{ $text ?? 'Buka' }}</a></th>
                                            @else
                                                <td @class(['rp-number' => $result->columns[$index]->type->isNumeric()])>{{ $text ?? '–' }}</td>
                                            @endif
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif
        </div>
    </div>
</x-filament-panels::page>
