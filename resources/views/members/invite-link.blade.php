<div style="display: grid; gap: .5rem;">
    <x-filament::input.wrapper>
        <x-filament::input type="text" readonly :value="$link?->url()" aria-label="Tautan undangan" onfocus="this.select()" />
    </x-filament::input.wrapper>
    <p style="margin: 0; font-size: .875rem;">
        Siapa pun yang memegang tautan ini bisa bergabung sebagai <strong>{{ $link?->role->getLabel() }}</strong>
        sampai {{ $link?->expires_at->timezone(config('crm.timezone'))->translatedFormat('j M Y') }}.
        Matikan kalau sudah tidak dipakai. Tautannya juga mati otomatis saat Anda mengeluarkan anggota.
    </p>
</div>
