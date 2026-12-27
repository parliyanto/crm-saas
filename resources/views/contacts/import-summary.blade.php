@php use App\Filament\Resources\Contacts\ContactResource; @endphp
<div class="im">
    <style>
        .im { --line: var(--gray-200); --muted: var(--gray-600); color: var(--gray-950); }
        .dark .im { --line: var(--gray-700); --muted: var(--gray-400); color: #fff; }
        .im h3 { margin: 1.5rem 0 .5rem; font-size: .875rem; font-weight: 600; }
        .im-lead { font-size: 1.125rem; font-weight: 600; }
        .im-list { margin: .5rem 0 0; font-size: .875rem; line-height: 1.7; }
        .im-scroll { overflow-x: auto; border: 1px solid var(--line); border-radius: .5rem; }
        .im table { width: 100%; border-collapse: collapse; font-size: .8125rem; }
        .im th, .im td { padding: .5rem .75rem; text-align: left; border-bottom: 1px solid var(--line); vertical-align: top; }
        .im tr:last-child td { border-bottom: 0; }
        .im th { font-weight: 600; white-space: nowrap; }
        .im-note { margin-top: .5rem; font-size: .8125rem; color: var(--muted); }
        .im-actions { display: flex; flex-wrap: wrap; gap: .75rem; margin-top: 1.5rem; }
    </style>

    @if ($summary)
        @php $count = fn (int $value) => number_format($value, 0, ',', '.'); @endphp
        <div class="im-lead">
            {{ $count($summary['new']) }} kontak baru {{ $done ? 'sudah masuk' : 'akan ditambahkan' }}
        </div>
        <div class="im-list">
            <div>{{ $count($summary['total']) }} baris dibaca dari file</div>
            @if ($summary['update'])
                <div>{{ $count($summary['update']) }} kontak lama {{ $done ? 'sudah dilengkapi' : 'akan dilengkapi' }}</div>
            @endif
            @if ($summary['skip'])
                <div>{{ $count($summary['skip']) }} baris dilewati karena dobel</div>
            @endif
            @if ($summary['error'])
                <div>{{ $count($summary['error']) }} baris bermasalah dan {{ $done ? 'tidak masuk' : 'tidak akan masuk' }}</div>
            @endif
        </div>

        @if ($summary['samples'])
            <h3>Contoh hasilnya</h3>
            <div class="im-scroll">
                <table>
                    <thead><tr><th>Nama</th><th>Telepon</th><th>Email</th><th>Perusahaan</th><th>Tag</th></tr></thead>
                    <tbody>
                        @foreach ($summary['samples'] as $row)
                            <tr>
                                @foreach ($row as $value)
                                    <td>{{ $value ?: '–' }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($summary['problems'])
            <h3>Baris yang tidak masuk</h3>
            <div class="im-scroll">
                <table>
                    <thead><tr><th>Baris</th><th>Nama</th><th>Alasan</th></tr></thead>
                    <tbody>
                        @foreach ($summary['problems'] as $problem)
                            <tr><td>{{ $problem['row'] }}</td><td>{{ $problem['name'] ?? '–' }}</td><td>{{ $problem['reason'] }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if (($rest = $summary['skip'] + $summary['error'] - count($summary['problems'])) > 0)
                <div class="im-note">Dan {{ $count($rest) }} baris lainnya.{{ $done ? ' Unduh untuk melihat semuanya.' : '' }}</div>
            @endif
        @endif

        @if ($done)
            <div class="im-actions">
                <x-filament::button tag="a" :href="ContactResource::getUrl()">Lihat kontak</x-filament::button>
                @if (isset($summary['download']))
                    <x-filament::button color="gray" wire:click="downloadProblems">Unduh baris yang tidak masuk</x-filament::button>
                @endif
                <x-filament::button tag="a" color="gray" :href="ContactResource::getUrl('import')">Impor file lain</x-filament::button>
            </div>
        @endif
    @endif
</div>
