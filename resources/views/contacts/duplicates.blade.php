@php use App\Filament\Resources\Contacts\ContactResource; @endphp
<x-filament-panels::page>
    <style>
        .dc { --line: var(--gray-200); --muted: var(--gray-600); display: grid; grid-template-columns: minmax(0, 1fr); gap: 1.25rem; min-width: 0; }
        .dark .dc { --line: var(--gray-700); --muted: var(--gray-400); }
        .dc p { margin: 0; color: var(--muted); }
        .dc-scroll { overflow-x: auto; }
        .dc table { width: 100%; border-collapse: collapse; font-size: .875rem; }
        .dc th, .dc td { padding: .5rem 1rem .5rem 0; text-align: left; vertical-align: top; border-bottom: 1px solid var(--line); }
        .dc th { font-weight: 600; white-space: nowrap; }
        .dc td.num { font-variant-numeric: tabular-nums; white-space: nowrap; }
        .dc td a { color: var(--primary-700); font-weight: 600; text-decoration: underline; text-underline-offset: 3px; }
        .dark .dc td a { color: var(--primary-400); }
        .dc-buttons { display: flex; flex-wrap: wrap; gap: .625rem; margin-top: 1rem; }
    </style>

    <div class="dc">
        @if ($groups->isEmpty())
            <x-filament::section heading="Tidak ada kontak dobel">
                <p>Yang dicari: nomor telepon, email, atau nama yang sama persis. Kontak lain bisa digabungkan dari halaman kontaknya.</p>
            </x-filament::section>
        @else
            <p>
                {{ $total }} kelompok kontak yang mirip.
                @if ($total > $groups->count()) Ditampilkan {{ $groups->count() }} dulu, sisanya muncul setelah ini dibereskan. @endif
                Nama yang sama belum tentu orang yang sama, jadi periksa dulu.
            </p>

            @foreach ($groups as $group)
                @php $ids = $group['contacts']->modelKeys(); @endphp
                <x-filament::section :heading="implode(', ', $group['reasons'])" wire:key="group-{{ implode('-', $ids) }}">
                    <div class="dc-scroll">
                        <table>
                            <thead>
                                <tr><th>Nama</th><th>Telepon</th><th>Email</th><th>Perusahaan</th><th>Penanggung jawab</th><th>Deal</th><th>Dibuat</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($group['contacts'] as $contact)
                                    <tr>
                                        <td><a href="{{ ContactResource::getUrl('edit', ['record' => $contact]) }}">{{ $contact->name }}</a></td>
                                        <td class="num">{{ $contact->phone ?? '–' }}</td>
                                        <td>{{ $contact->email ?? '–' }}</td>
                                        <td>{{ $contact->company?->name ?? '–' }}</td>
                                        <td>{{ $contact->owner?->name ?? '–' }}</td>
                                        <td class="num">{{ $contact->deals_count }}</td>
                                        <td class="num">{{ $contact->created_at->timezone(config('crm.timezone'))->translatedFormat('j M Y') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="dc-buttons">
                        {{ ($this->mergeAction)(['ids' => $ids]) }}
                        {{ ($this->ignoreAction)(['ids' => $ids]) }}
                    </div>
                </x-filament::section>
            @endforeach
        @endif
    </div>
</x-filament-panels::page>
