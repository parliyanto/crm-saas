<style>
    .gs-head { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: .25rem 1rem; }
    .gs-list { display: grid; margin: .5rem 0 0; padding: 0; list-style: none; }
    .gs-list li { display: grid; grid-template-columns: 1.5rem minmax(0, 1fr); gap: .75rem; padding: .75rem 0; border-top: 1px solid var(--gray-200); }
    .dark .gs-list li { border-color: var(--gray-700); }
    .gs-list li:first-child { border-top: 0; }
    .gs-mark { display: grid; place-items: center; width: 1.375rem; height: 1.375rem; margin-top: .0625rem; border: 1.5px solid var(--gray-400); border-radius: 50%; color: #fff; }
    .gs-done .gs-mark { border-color: var(--primary-700); background: var(--primary-700); }
    .gs-mark svg { width: .875rem; height: .875rem; }
    .gs-list a { font-weight: 600; text-decoration: underline; text-underline-offset: 3px; }
    .gs-done { opacity: .75; }
    .gs-hide { font-size: .8125rem; text-decoration: underline; text-underline-offset: 3px; cursor: pointer; }
</style>
<section class="db-card" aria-label="Langkah awal">
    <div class="gs-head">
        <h2>Langkah awal: {{ count(array_filter($steps, fn ($step) => $step['done'])) }} dari {{ count($steps) }} selesai</h2>
        <button type="button" class="gs-hide" wire:click="hideGuide">Sembunyikan</button>
    </div>
    <ol class="gs-list">
        @foreach ($steps as $step)
            <li @class(['gs-done' => $step['done']])>
                <span class="gs-mark" aria-hidden="true">@if ($step['done'])<x-filament::icon icon="heroicon-m-check" />@endif</span>
                <div>
                    @if ($step['done'])
                        {{ $step['title'] }} <span class="db-note">(selesai)</span>
                    @else
                        <a href="{{ $step['url'] }}">{{ $step['title'] }}</a>
                        <div class="db-note">{{ $step['note'] }}</div>
                    @endif
                </div>
            </li>
        @endforeach
    </ol>
</section>
