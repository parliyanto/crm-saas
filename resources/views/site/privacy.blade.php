@php
    use App\Support\Legal;

    $brand = config('app.name');
@endphp
<x-site-page :title="'Kebijakan privasi · '.$brand">
    <h1>Kebijakan privasi</h1>
    <p class="muted">Berlaku mulai {{ Legal::effectiveDate() }}</p>

    <p>Halaman ini menjelaskan data pribadi apa yang disimpan {{ $brand }}, untuk apa, dan apa saja hak Anda. Layanan ini disediakan oleh {{ Legal::seller() }} ("kami").</p>

    <h2>1. Dua jenis data</h2>
    <ul>
        <li><strong>Data pengguna</strong>: data orang yang punya akun di {{ $brand }}. Kami yang menentukan pemakaiannya, jadi kami adalah pengendali datanya.</li>
        <li><strong>Data pelanggan perusahaan</strong>: kontak, percakapan, dan transaksi yang dicatat perusahaan pemakai {{ $brand }}. Perusahaan itulah pengendali datanya. Kami hanya menyimpan dan mengolahnya untuk mereka. Kalau Anda adalah pelanggan sebuah perusahaan dan ingin melihat, memperbaiki, atau menghapus data Anda, hubungi perusahaan itu.</li>
    </ul>

    <h2>2. Data yang disimpan</h2>
    <div class="table"><table>
        <thead><tr><th scope="col">Data</th><th scope="col">Untuk apa</th></tr></thead>
        <tbody>
            <tr><td>Nama, email, dan kata sandi (tersimpan teracak, tidak bisa kami baca)</td><td>Membuat akun, masuk, dan mengirim email yang diperlukan</td></tr>
            <tr><td>Alamat IP, jenis browser, dan waktu terakhir memakai</td><td>Menjaga sesi login, keamanan, dan membantu saat ada masalah</td></tr>
            <tr><td>Nama perusahaan, alamat, telepon, email, dan NPWP yang diisi admin</td><td>Kop penawaran dan tagihan</td></tr>
            <tr><td>Riwayat pembayaran langganan. Nomor kartu dan rekening tidak kami simpan</td><td>Mengatur masa aktif, pembukuan, dan pajak</td></tr>
            <tr><td>Data pelanggan yang dimasukkan perusahaan: nama, telepon, email, catatan, deal, penawaran, tagihan, tiket, pesan WhatsApp beserta berkasnya, dan isian formulir website</td><td>Menjalankan fitur yang dipakai perusahaan itu</td></tr>
            <tr><td>Riwayat perubahan data beserta nama yang mengubah</td><td>Supaya perusahaan bisa menelusuri siapa mengubah apa</td></tr>
        </tbody>
    </table></div>
    <p>Kami memproses data pengguna untuk menjalankan perjanjian dengan Anda (<a href="{{ route('terms') }}">Ketentuan layanan</a>), memenuhi kewajiban hukum, dan menjaga keamanan layanan.</p>

    <h2 id="pihak-lain">3. Pihak lain yang ikut memproses</h2>
    <p>Kami tidak menjual data. Data hanya diteruskan ke pihak yang diperlukan untuk menjalankan layanan:</p>
    <ul>
        <li><strong>Penyedia server</strong>, tempat aplikasi, database, dan cadangannya disimpan.</li>
        <li><strong>Penyedia pengiriman email</strong>{{ config('mail.default') === 'resend' ? ' (Resend)' : '' }}: menerima alamat email dan isi email yang kami kirim, misalnya undangan dan pengingat.</li>
        <li><strong>Midtrans</strong>, kalau Anda membayar langganan secara online: menerima rincian tagihan dan data pembayaran yang Anda isi di halamannya.</li>
        <li><strong>Meta (WhatsApp)</strong>, hanya kalau perusahaan menghubungkan nomornya: mengirim dan menerima pesan.</li>
    </ul>
    <p>Sebagian pihak ini bisa memproses data di luar Indonesia. Kami juga bisa membuka data kalau diwajibkan hukum.</p>

    <h2>4. Cookie</h2>
    <p>Kami hanya memakai cookie yang diperlukan supaya Anda bisa masuk dan formulir tetap aman. Tidak ada cookie iklan atau pelacak.</p>

    <h2>5. Keamanan</h2>
    <p>Data tiap perusahaan dipisahkan, koneksi memakai https, dan akses di dalam perusahaan mengikuti peran yang diberikan adminnya. Semua pengguna bisa memasang verifikasi dua langkah. Panel kami untuk mengelola langganan hanya menampilkan jumlah data, bukan isinya. Kami membuka isi database hanya untuk menangani gangguan atau atas permintaan Anda.</p>
    <p>Kalau terjadi kegagalan pelindungan data pribadi, kami memberi tahu pihak yang terkena dan lembaga yang berwenang secara tertulis paling lambat 3 x 24 jam, sesuai undang-undang.</p>

    <h2>6. Berapa lama disimpan</h2>
    <ul>
        <li>Data perusahaan disimpan selama perusahaannya terdaftar, termasuk setelah langganannya berakhir, sampai adminnya menghapusnya.</li>
        <li>Penghapusan perusahaan dijalankan {{ Legal::DELETION_DAYS }} hari setelah diminta. Catatan pembayaran langganan, nama perusahaan, dan catatan siapa yang meminta penghapusan tetap disimpan untuk pembukuan dan pembuktian.</li>
        <li>Akun pengguna bisa dihapus sendiri setelah tidak lagi menjadi anggota perusahaan mana pun.</li>
        <li>Cadangan database tersimpan 14 hari di server, jadi data yang sudah dihapus masih ada di sana sampai cadangannya kedaluwarsa. Salinan cadangan di luar server disimpan paling lama 30 hari.</li>
    </ul>

    <h2>7. Hak Anda</h2>
    <p>Menurut Undang-Undang Nomor 27 Tahun 2022 tentang Pelindungan Data Pribadi, Anda berhak antara lain meminta informasi dan salinan data Anda, memperbaikinya, menarik persetujuan, serta meminta pemrosesannya dihentikan atau datanya dihapus.</p>
    <ul>
        <li>Nama, email, dan kata sandi bisa diubah di menu Profil.</li>
        <li>Admin bisa mengunduh semua data dan menghapus perusahaan di menu Profil perusahaan.</li>
        <li>Untuk permintaan lain, hubungi kami lewat kontak di bawah. Kami bisa meminta bukti bahwa Anda pemilik data tersebut.</li>
    </ul>

    <h2>8. Perubahan</h2>
    <p>Kalau kebijakan ini berubah, tanggal di atas ikut berubah. Perubahan penting kami beri tahukan lewat email ke admin perusahaan.</p>

    <h2>9. Kontak</h2>
    <p>{{ Legal::contact() }}</p>
</x-site-page>
