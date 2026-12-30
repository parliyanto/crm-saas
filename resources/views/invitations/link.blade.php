<x-card-page title="Undangan">
    @if ($state === 'invalid')
        <h1>Tautan tidak berlaku</h1>
        <p>Tautan undangan ini sudah kedaluwarsa, dimatikan, atau diganti dengan yang baru. Minta tautan terbaru ke admin perusahaan Anda.</p>
    @else
        <h1>Bergabung ke {{ $link->workspace->name }}</h1>

        @switch($state)
            @case('full')
                <p>Kuota pengguna di paket perusahaan ini sudah penuh. Minta admin menambah kuotanya, lalu buka tautan ini lagi.</p>
                @break
            @case('join')
                <p>Anda masuk sebagai <strong>{{ auth()->user()->email }}</strong> dan akan bergabung sebagai {{ $link->role->getLabel() }}.</p>
                <form method="post" action="{{ route('invite-links.join', $token) }}">
                    @csrf
                    <button>Bergabung</button>
                </form>
                <form method="post" action="{{ filament()->getPanel('app')->getLogoutUrl() }}">
                    @csrf
                    <button class="quiet">Keluar untuk memakai akun lain</button>
                </form>
                @break
            @case('guest')
                <p>Anda diundang sebagai {{ $link->role->getLabel() }}. Buat akun baru, atau masuk kalau sudah punya.</p>
                <a class="btn" href="{{ filament()->getPanel('app')->getRegistrationUrl() }}">Buat akun dan bergabung</a>
                <a class="link" href="{{ filament()->getPanel('app')->getLoginUrl() }}">Sudah punya akun? Masuk</a>
        @endswitch
    @endif
</x-card-page>
