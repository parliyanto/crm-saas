@php
    use App\Enums\OrderStatus;
    use App\Support\Rupiah;

    $contact = config('crm.support_contact') ?: 'penyedia '.config('app.name');
@endphp
<x-card-page title="Pembayaran" :refresh="$refresh">
    @if ($order->status === OrderStatus::Paid && $payment)
        <h1>Pembayaran diterima</h1>
        <p>{{ $order->label() }}. {{ $workspace->name }} aktif sampai {{ $payment->period_end->translatedFormat('j F Y') }}.</p>
        <a class="btn" href="{{ filament()->getPanel('app')->getUrl($workspace) }}">Buka CRM</a>
    @elseif ($order->status === OrderStatus::Paid)
        <h1>Pembayaran diterima</h1>
        <p>Perpanjangannya sedang kami periksa. Kalau belum aktif dalam sehari, hubungi {{ $contact }} dan sebutkan {{ $order->code }}.</p>
        <a class="btn" href="{{ $home }}">Kembali</a>
    @elseif ($order->isOpen())
        <h1>Menunggu pembayaran</h1>
        <p>{{ $order->label() }}, {{ Rupiah::format($order->amount) }}. Bayar sebelum {{ $order->expires_at->setTimezone(config('crm.timezone'))->translatedFormat('j F Y, H.i') }}.</p>
        <p>Kalau sudah membayar, tunggu sebentar. Halaman ini diperbarui sendiri.</p>
        <a class="btn" href="{{ $order->url }}">Lanjutkan pembayaran</a>
        <form method="post" action="{{ route('billing.cancel', [$workspace, $order]) }}">
            @csrf
            <button class="quiet">Batalkan</button>
        </form>
        <a class="link" href="{{ $home }}">Kembali</a>
    @else
        <h1>{{ $order->status === OrderStatus::Cancelled ? 'Pembayaran dibatalkan' : 'Waktu pembayaran habis' }}</h1>
        <p>{{ $order->label() }}, {{ Rupiah::format($order->amount) }}. Kalau Anda sudah terlanjur membayar, hubungi {{ $contact }} dan sebutkan {{ $order->code }}.</p>
        <a class="btn" href="{{ $home }}">Pilih paket lagi</a>
    @endif
</x-card-page>
