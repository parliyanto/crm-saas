<div class="ar">
    <style>
        .ar { --line: var(--gray-200); --muted: var(--gray-600); color: var(--gray-950); font-size: .875rem; }
        .dark .ar { --line: var(--gray-700); --muted: var(--gray-400); color: #fff; }
        .ar li { display: flex; flex-wrap: wrap; align-items: baseline; gap: .25rem .75rem; padding: .75rem 0; border-bottom: 1px solid var(--line); }
        .ar li:last-child { border-bottom: 0; }
        .ar-name { font-weight: 600; }
        .ar-time { margin-left: auto; font-size: .8125rem; color: var(--muted); }
        .ar-text { flex-basis: 100%; color: var(--muted); }
    </style>
    @if ($runs->isEmpty())
        <p>Aturan ini belum pernah jalan.</p>
    @else
        <ul>
            @foreach ($runs as $run)
                <li>
                    <span class="ar-name">{{ $run->deal->title ?? $run->contact->name ?? '–' }}</span>
                    <x-filament::badge :color="$run->status->getColor()">{{ $run->status->getLabel() }}</x-filament::badge>
                    <span class="ar-time">{{ $run->created_at->timezone(config('crm.timezone'))->translatedFormat('j M Y H.i') }}</span>
                    <span class="ar-text">{{ $run->message }}</span>
                </li>
            @endforeach
        </ul>
        @if ($runs->count() === $limit)
            <p class="ar-text">Hanya {{ $limit }} yang terbaru.</p>
        @endif
    @endif
</div>
