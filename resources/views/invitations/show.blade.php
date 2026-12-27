<x-card-page title="Undangan">
    @if ($state === 'invalid')
        <h1>Undangan tidak berlaku</h1>
        <p>Tautan ini sudah dipakai, kedaluwarsa, atau diganti dengan yang baru. Minta admin mengirim ulang undangannya.</p>
    @else
        <h1>Bergabung ke {{ $invitation->workspace->name }}</h1>
        <p>Undangan untuk <strong>{{ $invitation->email }}</strong> sebagai {{ $invitation->role->getLabel() }}.</p>

        @switch($state)
            @case('full')
                <p>Kuota pengguna di paket perusahaan ini sudah penuh. Minta admin menambah kuotanya, lalu buka tautan ini lagi.</p>
                @break
            @case('accept')
                <form method="post" action="{{ route('invitations.accept', $token) }}">
                    @csrf
                    <button>Terima undangan</button>
                </form>
                @break
            @case('login')
                <a class="btn" href="{{ filament()->getPanel('app')->getLoginUrl() }}">Masuk untuk bergabung</a>
                @break
            @case('register')
                <a class="btn" href="{{ filament()->getPanel('app')->getRegistrationUrl() }}">Buat akun dan bergabung</a>
                @break
            @case('wrong-account')
                <p>Anda sedang masuk sebagai {{ auth()->user()->email }}. Keluar dulu, lalu buka tautan ini lagi.</p>
                <form method="post" action="{{ filament()->getPanel('app')->getLogoutUrl() }}">
                    @csrf
                    <button>Keluar</button>
                </form>
        @endswitch
    @endif
</x-card-page>
