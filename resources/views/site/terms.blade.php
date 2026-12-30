@php
    use App\Support\Legal;

    $brand = config('app.name');
    $seller = Legal::seller();
    $trial = config('crm.trial_days');
    $grace = config('crm.grace_days');
@endphp
<x-site-page :title="'Ketentuan layanan · '.$brand">
    <h1>Ketentuan layanan</h1>
    <p class="muted">Berlaku mulai {{ Legal::effectiveDate() }}</p>

    <p>Ketentuan ini mengatur pemakaian {{ $brand }}, layanan pencatatan pelanggan dan penjualan yang disediakan oleh {{ $seller }} ("kami"). Dengan membuat akun, Anda menyetujui ketentuan ini. Kalau Anda mendaftar untuk sebuah perusahaan, Anda menyatakan berwenang mewakilinya.</p>

    <h2>1. Akun</h2>
    <ul>
        <li>Isi data pendaftaran dengan benar, dan pakai satu akun untuk satu orang.</li>
        <li>Jaga kerahasiaan kata sandi dan kunci API. Kegiatan yang dilakukan lewat akun Anda menjadi tanggung jawab Anda, kecuali terjadi karena kelalaian kami.</li>
        <li>Admin perusahaan menentukan siapa yang boleh masuk dan apa yang boleh dilihatnya.</li>
        <li>Segera hubungi kami kalau akun Anda dipakai orang lain.</li>
    </ul>

    <h2>2. Masa coba dan langganan</h2>
    <ul>
        <li>Perusahaan baru mendapat masa coba {{ $trial }} hari tanpa biaya dan tanpa perlu memasukkan cara pembayaran.</li>
        <li>Setelah itu, layanan dibayar di muka untuk jangka waktu yang dipilih. Harga paket tertulis di halaman Harga dan menu Langganan.</li>
        <li>Langganan tidak diperpanjang otomatis dan kami tidak menarik dana sendiri. Kami mengirim pengingat lewat email sebelum masa aktif berakhir.</li>
        <li>Kalau belum diperpanjang, akses ditutup {{ $grace > 0 ? "{$grace} hari setelah masa aktif langganan berakhir" : 'setelah masa aktif langganan berakhir' }}. Akses setelah masa coba ditutup begitu masa cobanya berakhir. Data tetap tersimpan sesuai bagian 6.</li>
        <li>Perubahan harga berlaku untuk pembayaran berikutnya, tidak untuk masa aktif yang sudah dibayar.</li>
    </ul>

    <h2>3. Naik paket, turun paket, dan pengembalian dana</h2>
    <ul>
        <li>Naik paket bisa kapan saja dengan membayar selisih harga untuk sisa masa aktif. Turun paket berlaku saat perpanjangan.</li>
        <li>Pembayaran yang sudah masuk tidak dikembalikan kalau Anda berhenti di tengah masa aktif. Anda tetap bisa memakai layanan sampai masa aktifnya habis.</li>
        <li>Pembayaran ganda atau salah jumlah kami kembalikan atau kami jadikan tambahan masa aktif, sesuai pilihan Anda.</li>
        <li>Kalau kami menghentikan layanan atau menutup akses Anda tanpa pelanggaran dari pihak Anda, kami mengembalikan biaya untuk sisa masa aktif yang belum terpakai.</li>
    </ul>

    <h2>4. Yang tidak boleh dilakukan</h2>
    <ul>
        <li>Mengirim spam, penipuan, atau pesan ke orang yang tidak setuju dihubungi.</li>
        <li>Menyimpan atau menyebarkan isi yang melanggar hukum atau hak orang lain.</li>
        <li>Mencoba membuka data perusahaan lain, mengganggu server, atau mencari celah keamanan tanpa izin tertulis dari kami.</li>
        <li>Menjual ulang layanan ini tanpa persetujuan tertulis dari kami.</li>
    </ul>
    <p>Kalau ketentuan ini dilanggar, kami bisa menutup akses. Kami memberi tahu lebih dulu, kecuali penutupannya mendesak untuk melindungi pengguna lain atau diwajibkan hukum.</p>

    <h2>5. Data Anda</h2>
    <ul>
        <li>Data yang Anda masukkan tetap milik Anda. Kami tidak menjualnya dan tidak memakainya untuk beriklan.</li>
        <li>Untuk data pelanggan yang Anda simpan di {{ $brand }}, perusahaan Anda adalah <strong>pengendali data pribadi</strong> dan kami adalah <strong>prosesor</strong>, sebagaimana dimaksud Undang-Undang Nomor 27 Tahun 2022 tentang Pelindungan Data Pribadi.</li>
        <li>Anda bertanggung jawab memiliki dasar yang sah untuk menyimpan data itu dan menghubungi orangnya.</li>
        <li>Kami memproses data itu hanya untuk menjalankan layanan sesuai perintah Anda, menjaga kerahasiaannya, dan membantu Anda memenuhi permintaan orang yang datanya disimpan.</li>
        <li>Anda menyetujui kami memakai pihak lain yang tertulis di <a href="{{ route('privacy') }}#pihak-lain">Kebijakan privasi</a> untuk menjalankan layanan. Kalau daftarnya bertambah, kami memberi tahu lebih dulu, dan Anda bisa berhenti kalau keberatan.</li>
        <li>Kalau terjadi kegagalan pelindungan yang mengenai data Anda, kami memberi tahu Anda tanpa menunda, supaya Anda bisa memenuhi batas waktu pemberitahuan 3 x 24 jam menurut undang-undang tersebut.</li>
    </ul>

    <h2>6. Berhenti dan menghapus data</h2>
    <ul>
        <li>Anda bisa berhenti kapan saja dengan tidak memperpanjang langganan.</li>
        <li>Admin perusahaan bisa mengunduh data perusahaan selama aksesnya terbuka. Kalau aksesnya sudah tertutup, hubungi kami untuk meminta salinannya.</li>
        <li>Data perusahaan yang berhenti tetap kami simpan supaya bisa dipakai lagi, sampai adminnya meminta penghapusan.</li>
        <li>Admin bisa menghapus perusahaan beserta isinya dari menu Profil perusahaan. Penghapusannya dilakukan setelah {{ Legal::DELETION_DAYS }} hari dan bisa dibatalkan sebelum itu.</li>
    </ul>

    <h2>7. Layanan pihak lain</h2>
    <p>Beberapa fitur bergantung pada layanan lain, misalnya WhatsApp dari Meta. Biaya, aturan, dan gangguan di layanan itu berada di luar kendali kami. Biaya pesan WhatsApp ditagih Meta langsung ke perusahaan Anda.</p>

    <h2>8. Ketersediaan dan tanggung jawab</h2>
    <ul>
        <li>Kami berusaha menjaga layanan tetap berjalan dan mencadangkan database setiap hari, tetapi tidak menjamin layanan bebas gangguan.</li>
        <li>Anda tetap bertanggung jawab memeriksa angka di penawaran, tagihan, dan laporan sebelum dipakai. {{ $brand }} bukan aplikasi pembukuan atau pajak.</li>
        <li>Sepanjang diperbolehkan hukum, tanggung jawab kami atas kerugian yang timbul dari pemakaian layanan paling banyak sebesar biaya yang Anda bayar kepada kami dalam 12 bulan terakhir. Batas ini tidak berlaku untuk kesengajaan atau kelalaian berat.</li>
    </ul>

    <h2>9. Perubahan ketentuan</h2>
    <p>Kalau ada perubahan penting, kami memberi tahu admin perusahaan lewat email paling lambat 14 hari sebelum berlaku. Kalau tidak setuju, Anda bisa berhenti sebelum tanggal itu dan mendapat pengembalian biaya untuk sisa masa aktif.</p>

    <h2>10. Hukum yang berlaku</h2>
    <p>Ketentuan ini tunduk pada hukum Republik Indonesia. Perselisihan diselesaikan lebih dulu dengan musyawarah. Kalau tidak tercapai dalam 30 hari, perselisihan diselesaikan melalui pengadilan negeri di tempat kedudukan kami.</p>

    <h2>11. Kontak</h2>
    <p>{{ Legal::contact() }}</p>
</x-site-page>
