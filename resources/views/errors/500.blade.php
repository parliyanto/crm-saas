<x-card-page title="Ada kesalahan di sistem kami">
    <h1>Ada kesalahan di sistem kami</h1>
    <p>Permintaan Anda belum berhasil. Coba lagi beberapa saat lagi.{{ config('crm.support_contact') ? ' Kalau masih terjadi, hubungi '.config('crm.support_contact').'.' : '' }}</p>
    <button type="button" onclick="location.reload()">Coba lagi</button>
</x-card-page>
