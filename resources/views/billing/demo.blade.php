<x-card-page title="Pembayaran contoh">
    <h1>Pembayaran contoh</h1>
    <p>Halaman ini hanya ada di laptop, sebagai pengganti halaman Midtrans. Tidak ada uang sungguhan.</p>
    <p class="plan"><strong>{{ \App\Support\Rupiah::format($order->amount) }}</strong><br>{{ $order->label() }}</p>
    <form method="post">
        @csrf
        <button>Anggap sudah dibayar</button>
    </form>
    <a class="link" href="{{ route('billing.show', [$workspace, $order]) }}">Kembali tanpa membayar</a>
</x-card-page>
