<div class="hs">
    <style>
        .hs { --line: var(--gray-200); --muted: var(--gray-600); color: var(--gray-950); font-size: .875rem; }
        .dark .hs { --line: var(--gray-700); --muted: var(--gray-400); color: #fff; }
        .hs li { padding: .875rem 0; border-bottom: 1px solid var(--line); }
        .hs li:first-child { padding-top: 0; }
        .hs li:last-child { border-bottom: 0; }
        .hs-head { display: flex; flex-wrap: wrap; align-items: baseline; gap: .25rem .75rem; }
        .hs-actor { font-weight: 600; }
        .hs-time { margin-left: auto; font-size: .8125rem; color: var(--muted); }
        .hs dl { display: grid; grid-template-columns: minmax(6rem, 9rem) 1fr; gap: .375rem .75rem; margin-top: .5rem; }
        .hs dt, .hs-from, .hs-note { color: var(--muted); }
        .hs dd { min-width: 0; overflow-wrap: anywhere; white-space: pre-line; }
        .hs dd p { white-space: normal; }
        .hs summary { cursor: pointer; color: var(--muted); }
    </style>
    @if ($changes->isEmpty())
        <p>Belum ada perubahan yang tercatat.</p>
    @else
        <ul>
            @foreach ($changes as $change)
                <li>
                    <div class="hs-head">
                        <span class="hs-actor">{{ $change->actor() }}</span>
                        @if ($change->event !== App\Enums\ChangeEvent::Updated)
                            <x-filament::badge :color="$change->event->getColor()">{{ $change->event->getLabel() }}</x-filament::badge>
                        @endif
                        <span class="hs-time">{{ $change->created_at->timezone(config('crm.timezone'))->translatedFormat('j M Y H.i') }}</span>
                    </div>
                    @if ($change->diff)
                        <dl>
                            @foreach ($change->diff as $item)
                                <dt>{{ $item['label'] }}</dt>
                                @if (mb_strlen($item['from'].$item['to']) > 200)
                                    <dd><details><summary>Lihat isinya</summary><span class="hs-from">Sebelumnya:</span> {{ $item['from'] ?? 'kosong' }}

<span class="hs-from">Menjadi:</span> {{ $item['to'] ?? 'kosong' }}</details></dd>
                                @else
                                    <dd><span class="hs-from">{{ $item['from'] ?? 'kosong' }}</span> → {{ $item['to'] ?? 'kosong' }}</dd>
                                @endif
                            @endforeach
                        </dl>
                    @endif
                </li>
            @endforeach
        </ul>
        @if ($changes->count() === $limit)
            <p class="hs-note">Hanya {{ $limit }} yang terbaru.</p>
        @endif
    @endif
    @if ($isPartial)
        <p class="hs-note">Perubahan sebelum fitur riwayat dipasang tidak tercatat.</p>
    @endif
</div>
