<div class="wf" x-data="{ copied: null, copy(name, text) { navigator.clipboard.writeText(text).then(() => { this.copied = name; setTimeout(() => this.copied = null, 2000) }) } }">
    <style>
        .wf { display: grid; gap: 1.5rem; font-size: .875rem; color: var(--gray-950); }
        .dark .wf { color: #fff; }
        .wf h3 { margin: 0 0 .25rem; font-weight: 600; font-size: .9375rem; }
        .wf p { margin: 0 0 .5rem; color: var(--gray-600); }
        .dark .wf p { color: var(--gray-400); }
        .wf pre { margin: 0 0 .5rem; padding: .75rem; white-space: pre-wrap; overflow-wrap: anywhere; max-height: 12rem; overflow-y: auto; font-size: .8125rem; background: var(--gray-100); border-radius: .5rem; }
        .dark .wf pre { background: var(--gray-800); }
        .wf-warn { padding: .75rem; border: 1px solid var(--warning-500); border-radius: .5rem; }
    </style>
    @if ($isLocal)
        <div class="wf-warn">CRM ini masih berjalan di laptop, jadi formulirnya baru bisa dibuka dari laptop ini. Ambil lagi tautan dan kodenya setelah CRM dipasang di server.</div>
    @endif
    @foreach ([
        ['link', 'Tautan', 'Bagikan di bio Instagram, WhatsApp, atau kartu nama.', $form->url()],
        ['embed', 'Kode untuk website', 'Tempel di halaman website, misalnya lewat blok "HTML" di WordPress.', $form->embedCode()],
    ] as [$name, $title, $help, $text])
        <section>
            <h3>{{ $title }}</h3>
            <p>{{ $help }}</p>
            <pre x-ref="{{ $name }}">{{ $text }}</pre>
            <x-filament::button color="gray" size="sm" x-on:click="copy('{{ $name }}', $refs.{{ $name }}.textContent)">
                <span x-text="copied === '{{ $name }}' ? 'Tersalin' : 'Salin'">Salin</span>
            </x-filament::button>
        </section>
    @endforeach
</div>
