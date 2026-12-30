@php
    $brand = config('app.name');
    $contact = config('crm.support_contact') ?: config('crm.business.email');
@endphp
<x-site-page :title="'Bantuan · '.$brand" :description="'Cara memakai '.$brand.', dari mengisi data pertama sampai mengirim tagihan.'">
    <h1>Bantuan</h1>
    <p>Jawaban singkat untuk hal yang paling sering ditanyakan.{{ $contact ? " Belum ketemu? Hubungi {$contact}." : '' }}</p>

    <h2 id="mulai">Mulai memakai</h2>
    <ol>
        <li><strong>Lengkapi profil perusahaan.</strong> Klik nama perusahaan di kiri atas, lalu Profil perusahaan. Alamat dan cara pembayaran di sana tampil di penawaran dan tagihan.</li>
        <li><strong>Masukkan kontak.</strong> Di halaman Kontak, tekan "Impor dari Excel" atau buat satu per satu.</li>
        <li><strong>Buat deal.</strong> Deal adalah satu peluang penjualan, misalnya "Pengadaan 10 kursi". Pindahkan kartunya di Pipeline setiap kali ada kemajuan.</li>
        <li><strong>Undang tim.</strong> Klik nama perusahaan, lalu "Undang anggota".</li>
    </ol>

    <h2 id="kontak">Kontak dan deal</h2>
    <details><summary>Format Excel apa yang bisa diimpor?</summary><p>File .xlsx atau CSV, paling banyak 2.000 baris dan 5 MB sekali impor. Baris pertama berisi judul kolom. File .xls lama perlu disimpan ulang sebagai .xlsx.</p></details>
    <details><summary>Kenapa rekan saya tidak melihat kontak saya?</summary><p>Orang dengan peran Sales hanya melihat kontak, deal, penawaran, dan tagihan miliknya. Manajer dan Admin melihat semuanya. Peran diubah admin di Pengaturan > Anggota tim.</p></details>
    <details><summary>Bagaimana mengganti nama tahap pipeline?</summary><p>Manajer atau admin membukanya di Pengaturan > Tahap pipeline.</p></details>
    <details><summary>Ada kontak yang tercatat dua kali.</summary><p>Manajer atau admin menekan "Kontak dobel" di halaman Kontak. Deal, chat, dan lainnya dipindahkan ke kontak yang dipertahankan.</p></details>

    <h2 id="penawaran">Penawaran dan tagihan</h2>
    <details><summary>Bagaimana membuat penawaran?</summary><p>Buka dealnya, lalu tekan "Buat penawaran". Setelah isinya benar, kirim ke pelanggan. Pelanggan membukanya lewat tautan tanpa login.</p></details>
    <details><summary>Isinya salah, tetapi sudah terkirim.</summary><p>Tekan "Revisi". Penawaran kembali menjadi draf dan tautan lamanya tidak berlaku. Tagihan juga bisa direvisi selama belum ada pembayaran yang dicatat.</p></details>
    <details><summary>Bagaimana menagih uang muka?</summary><p>Setelah penawaran disetujui, tekan "Buat tagihan", pilih "Uang muka (DP)", lalu isi persentasenya. Sisanya ditagih dengan tombol yang sama.</p></details>
    <details><summary>Kenapa penawaran saya harus disetujui dulu?</summary><p>Diskonnya melewati batas yang diatur perusahaan. Tekan "Minta persetujuan harga" dan tulis alasannya.</p></details>

    <h2 id="whatsapp">WhatsApp</h2>
    <details><summary>Bagaimana menghubungkan nomor?</summary><p>Admin membuka Pengaturan > WhatsApp dan mengikuti langkah di halaman itu. Butuh akun WhatsApp Cloud API dari Meta. Nomor yang dihubungkan tidak bisa lagi dipakai di aplikasi WhatsApp.</p></details>
    <details><summary>Kenapa saya tidak bisa membalas pesan lama?</summary><p>Aturan Meta: pesan bebas hanya bisa dikirim dalam 24 jam sejak pesan terakhir pelanggan. Setelah itu, pakai template yang sudah disetujui Meta.</p></details>
    <details><summary>Bagaimana kalau pelanggan tidak mau menerima broadcast?</summary><p>Kalau ia membalas "berhenti" atau "stop", nomornya otomatis dilewati di broadcast berikutnya. Chat biasa tetap berjalan.</p></details>

    <h2 id="akun">Akun dan keamanan</h2>
    <details><summary>Lupa kata sandi.</summary><p>Di halaman masuk, tekan "Lupa kata sandi" dan buka tautan yang dikirim ke email Anda. Periksa juga folder spam.</p></details>
    <details><summary>HP untuk verifikasi dua langkah hilang.</summary><p>Masuk memakai salah satu kode pemulihan yang Anda simpan saat memasangnya. Kalau kodenya juga hilang, hubungi kami.</p></details>
    <details><summary>Bagaimana mengeluarkan anggota yang berhenti bekerja?</summary><p>Admin membuka Pengaturan > Anggota tim, lalu "Keluarkan". Aksesnya langsung hilang, dan kontak serta deal miliknya pindah ke admin itu.</p></details>

    <h2 id="langganan">Langganan dan data</h2>
    <details><summary>Bagaimana memperpanjang?</summary><p>Admin membuka Pengaturan > Langganan. Masa aktif yang baru disambung dari tanggal berakhir yang lama, jadi membayar lebih awal tidak merugikan.</p></details>
    <details><summary>Di mana bukti pembayarannya?</summary><p>Di Pengaturan > Langganan, bagian Riwayat pembayaran, tekan "Bukti" di baris pembayarannya.</p></details>
    <details><summary>Bagaimana mengunduh semua data perusahaan?</summary><p>Admin membuka Profil perusahaan, lalu "Unduh semua data". Hasilnya satu file Excel dengan lembar untuk tiap jenis data. Foto dan dokumen dari chat tidak ikut di dalamnya.</p></details>
    <details><summary>Bagaimana menghapus perusahaan?</summary><p>Admin membuka Profil perusahaan, lalu "Hapus perusahaan". Datanya dihapus setelah {{ \App\Support\Legal::DELETION_DAYS }} hari, dan bisa dibatalkan sebelum itu.</p></details>
</x-site-page>
