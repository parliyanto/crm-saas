@php
    use App\Support\Rupiah;

    $suspended = $workspace->isSuspended();
    $what = $workspace->plan_id ? 'Langganan' : 'Masa coba';
@endphp
<x-card-page title="Akses ditutup">
    @if ($suspended)
        <h1>Akses {{ $workspace->name }} sedang dinonaktifkan</h1>
        <p>Data perusahaan tetap tersimpan. Untuk mengaktifkannya lagi, hubungi {{ config('crm.support_contact') ?: 'penyedia '.config('app.name') }}.</p>
    @else
        <h1>{{ $what }} {{ $workspace->name }} sudah berakhir</h1>
        <p>Berlaku sampai {{ $workspace->active_until->translatedFormat('j F Y') }}. Data perusahaan tetap tersimpan dan bisa dibuka lagi setelah pembayaran diterima.</p>

        @if ($isAdmin)
            @if (session('billing_error'))
                <p class="error" role="alert">{{ session('billing_error') }}</p>
            @endif
            @if ($openOrder)
                <a class="btn" href="{{ route('billing.show', [$workspace, $openOrder]) }}">Lanjutkan pembayaran</a>
            @else
            @foreach ($plans as $plan)
                <div class="plan">
                    <strong>{{ $plan->name }}</strong>, {{ Rupiah::format($plan->price) }} per bulan<br>{{ $plan->userLimitLabel() }}
                    @includeWhen($checkout, 'billing.pay-form')
                </div>
            @endforeach
            @endif
            @if (! $checkout)
                <p>{{ \App\Models\Payment::instructions() }}</p>
            @elseif (config('crm.payment_info'))
                <p>Cara lain: {{ config('crm.payment_info') }}</p>
            @endif
        @else
            <p>Minta admin perusahaan Anda memperpanjangnya.</p>
        @endif
    @endif

    @foreach ($others as $other)
        <a class="btn" href="{{ filament()->getPanel('app')->getUrl($other) }}">Buka {{ $other->name }}</a>
    @endforeach

    <form method="post" action="{{ filament()->getPanel('app')->getLogoutUrl() }}">
        @csrf
        <button class="quiet">Keluar</button>
    </form>
</x-card-page>
