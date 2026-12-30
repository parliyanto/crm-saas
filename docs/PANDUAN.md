# Panduan CRM

CRM untuk banyak perusahaan (SaaS): kontak, perusahaan, dan pipeline penjualan, dengan data tiap perusahaan terpisah.

## Menjalankan di laptop

    .\crm serve

Buka http://localhost:8100. Email (misalnya undangan) tidak benar-benar terkirim; isinya ada di `storage/logs/laravel.log`. Untuk mengirim sungguhan, lihat bagian Email.

Kalau sesekali halaman tampil separuh atau kosong, muat ulang. Jawabannya kadang terputus di sekitar 64 KB antara server bawaan PHP dan Chrome; ini juga terjadi pada skrip di luar CRM. Penyebab pastinya belum diketahui. Server sungguhan tidak memakai server bawaan ini.

Alamat itu membuka halaman depan untuk calon pelanggan. Yang sudah masuk langsung dibawa ke CRM-nya (`/app`).

Akun contoh, semua dengan password `password`:

| Email | Peran |
|---|---|
| admin@demo.test | Admin, Maju Jaya |
| manajer@demo.test | Manajer, Maju Jaya |
| sales@demo.test | Sales, Maju Jaya |
| admin@sebelah.test | Admin, Toko Sebelah |
| pemilik@demo.test | Pemilik CRM, masuk lewat `/pemilik` |

Mengulang data contoh dari awal (menghapus semua isi database): `.\crm migrate:fresh --seed`

## Halaman untuk umum

| Alamat | Isi |
|---|---|
| `/` | Halaman depan: fitur, harga, dan pertanyaan umum. Harganya diambil dari paket yang ditawarkan di panel pemilik |
| `/bantuan` | Panduan singkat untuk pengguna |
| `/ketentuan` dan `/privasi` | Ketentuan layanan dan kebijakan privasi |

- Nama usaha, alamat, dan email di halaman itu dari `CRM_BUSINESS_NAME`, `CRM_BUSINESS_ADDRESS`, dan `CRM_BUSINESS_EMAIL`.
- **Ketentuan dan kebijakan privasi masih berupa draf.** Minta ahli hukum membacanya sebelum menjual, terutama bagian pengembalian dana dan batas tanggung jawab. Isinya di `resources/views/site`. Setiap kali diubah, ganti tanggal `VERSION` di `app/Support/Legal.php`.
- Pendaftar wajib menyetujui keduanya. Tanggal versi dan waktu setujunya dicatat di akunnya. Akun yang dibuat sebelum ini tidak punya catatan itu.
- Gambar di halaman depan ada di `public/images`, diambil dari data contoh.

## Data dan penghapusan

- **Unduh semua data**: admin, di Profil perusahaan. Satu file Excel, satu lembar per jenis data. Berkas dari chat tidak ikut. Untuk pelanggan yang aksesnya sudah tertutup: `.\crm crm:export alamat-perusahaan tujuan.xlsx`.
- **Hapus perusahaan**: admin, di Profil perusahaan, dengan mengetik nama dan kata sandi. Aksesnya langsung tertutup dan semua admin mendapat email. Setelah 14 hari, `crm:erase` (tiap pukul 03.00) menghapus isinya. Sebelum itu, admin bisa membatalkannya dengan membuka CRM seperti biasa. Nama perusahaan dan riwayat pembayarannya tetap ada untuk pembukuan.
- **Hapus akun**: di menu Profil, setelah tidak lagi menjadi anggota perusahaan mana pun.
- Data yang sudah dihapus masih ada di cadangan sampai cadangannya kedaluwarsa. Kalau memulihkan cadangan lama, hapus lagi perusahaan yang sudah meminta dihapus.

## Panel pemilik

http://localhost:8100/pemilik, untuk penjual CRM: daftar perusahaan yang mendaftar, jumlah pengguna dan datanya, serta kapan terakhir dipakai. Isi data pelanggan (nama kontak, deal, penawaran, tagihan) tidak ditampilkan.

Aksesnya hanya bisa diberikan dari server, untuk akun yang sudah terdaftar:

    .\crm crm:owner email@anda.com
    .\crm crm:owner email@anda.com --revoke

- **Nonaktifkan** menutup CRM untuk semua anggota perusahaan itu (termasuk tab yang sudah terbuka), tautan penawaran dan tagihan, undangan, dan pengingatnya. Data tidak dihapus dan bisa diaktifkan lagi.
- Kontak yang tampil di halaman penutupan diatur di `CRM_SUPPORT_CONTACT`.
- "Terakhir dipakai" dicatat saat halaman dibuka, paling sering sekali per 10 menit.

## Paket dan langganan

Pelanggan membayar online (lihat bagian berikutnya), atau lewat transfer yang dicatat pemilik di panel: Perusahaan > Catat pembayaran.

- Perusahaan baru mendapat masa coba 14 hari tanpa batas pengguna (`CRM_TRIAL_DAYS`).
- Lewat jatuh tempo, pelanggan berbayar diberi kelonggaran 3 hari (`CRM_GRACE_DAYS`), lalu aksesnya tertutup sendiri. Masa coba tertutup sehari setelah tanggal terakhirnya.
- Pembayaran menyambung masa aktif yang masih berjalan. Kalau aksesnya sudah tertutup, dihitung dari hari pembayaran dicatat.
- **Naik paket** langsung mengganti paket tanpa mengubah tanggal berakhir. Biayanya selisih harga dikali sisa masa aktif. Contoh: dari Rp 149.000 ke Rp 349.000 dengan sisa 3 bulan, bayarnya Rp 600.000. Yang dipakai harga paket saat ini, bukan harga saat pelanggan dulu membayar.
- Selisih yang dibayar lewat transfer dicatat di Perusahaan > menu titik tiga > Naikkan paket. Jangan memakai "Catat pembayaran" untuk ini, karena sisa masa aktifnya ikut naik paket tanpa dibayar.
- "Atur langganan" mengubah tanggal tanpa pembayaran, misalnya memperpanjang masa coba. Tanggal kosong berarti tanpa batas waktu.
- Salah catat dibatalkan di menu Pembayaran; hanya pembayaran terakhir tiap perusahaan yang bisa.
- Batas pengguna menghitung anggota dan undangan yang belum diterima. Yang sudah bergabung tidak dikeluarkan walau melebihi batas.
- Cara membayar lewat transfer yang dilihat pelanggan diatur di `CRM_PAYMENT_INFO`.
- Perusahaan yang ada sebelum fitur ini dibuat berstatus tanpa batas.

## Pembayaran online

Admin perusahaan memilih paket dan lama langganan di halaman Langganan, atau di halaman penutupan kalau aksesnya sudah berakhir, lalu membayar di halaman Midtrans. Masa aktifnya bertambah sendiri begitu uang masuk. Semua tagihan ada di `/pemilik` > Pembayaran online.

| Pengaturan | Yang terjadi |
|---|---|
| Laptop, `MIDTRANS_SERVER_KEY` kosong | Halaman bayar contoh, tanpa akun Midtrans |
| Laptop, kunci sandbox | Halaman Midtrans asli dengan uang percobaan |
| Server, kunci production dan `MIDTRANS_PRODUCTION=true` | Uang sungguhan |
| Server, kunci kosong atau sandbox | Tidak ditawarkan; pelanggan hanya melihat `CRM_PAYMENT_INFO` |

- Tagihan berlaku 24 jam. Satu perusahaan hanya punya satu tagihan yang menunggu.
- **Naik paket** bisa kapan saja dengan membayar selisihnya (lihat Paket dan langganan). Pindah ke paket lebih murah baru bisa mulai 7 hari sebelum masa aktif berakhir.
- Kalau langganannya berubah sebelum tagihan naik paket dibayar, paketnya tidak diganti otomatis dan pemilik diberi tahu, karena biayanya sudah tidak cocok.
- Paket dengan batas pengguna di bawah jumlah anggota tidak bisa dipilih.
- Notifikasi yang tidak sampai disusul oleh `crm:check-payments` tiap 10 menit. Di laptop, ini juga jalan kalau `.\crm schedule:work` menyala.
- Pengembalian dana, kartu yang dicurigai, dan pembayaran yang tidak cocok tidak diproses otomatis. Pemilik mendapat email dan tandanya muncul di menu.
- DANA, OVO, dan paylater tidak ditawarkan.

## Dashboard

Halaman pertama setelah masuk. Sales melihat angkanya sendiri; manajer dan admin melihat semua, dan bisa memilih satu orang.

- **Menang** dan **gagal** dihitung dari tanggal deal pindah ke tahap itu, sesuai periode yang dipilih (batas bulan memakai WIB).
- **Deal berjalan** dan **follow-up terlambat** selalu keadaan saat ini, tidak ikut periode.
- **Tingkat menang** = deal menang dibagi semua deal yang sudah selesai (menang dan gagal).

### Laporan Excel

Tombol "Unduh laporan" di dashboard, khusus manajer dan admin. Rentang tanggalnya bebas, paling lama 5 tahun dan 20.000 deal per file.

- Sheet **Ringkasan**: total, per bulan, per penanggung jawab, dan per sumber prospek. Sheet **Daftar deal**: semua deal yang selesai, siap disaring.
- Hitungannya sama dengan dashboard. Sumber prospek diambil dari kontaknya.
- Kolom tambahan deal ikut di sheet Daftar deal.

## Laporan buatan sendiri

Penjualan > Laporan. Pilih datanya (deal, kontak, penawaran, tagihan, atau tiket), angka yang dihitung, pengelompokan, rentang waktu, dan saringannya, lalu simpan. Hasilnya berupa grafik, tabel rekap, dan daftar datanya. "Mulai dari contoh" berisi tujuh laporan siap pakai yang bisa diubah dulu.

- Angkanya bisa berupa jumlah data, total, atau rata-rata. Rata-rata hanya menghitung data yang isinya ada.
- Tanggal dikelompokkan per bulan menurut zona waktu perusahaan. Bulan tanpa data tetap tampil dengan angka 0.
- Semua saringan harus terpenuhi, paling banyak 10. Kolom tambahan juga bisa dipakai untuk menyaring, mengelompokkan, dan menghitung.
- Tekan satu baris di rekap untuk melihat data di baliknya. Rentang waktu di halaman hasil hanya mengganti tampilan, tidak mengubah laporan yang tersimpan.
- "Unduh Excel" berisi rekap dan semua datanya, paling banyak 20.000 baris.
- Laporan hanya dilihat pembuatnya, kecuali manajer atau admin menyalakan "Bagikan ke tim". Di laporan yang dibagikan, sales tetap hanya melihat angka dari datanya sendiri.
- Kalau kolom tambahan yang dipakai laporan dihapus, halamannya memberi tahu bagian mana yang dilewati.
- Kalau anggota dikeluarkan, laporannya ikut pindah bersama deal-nya.

## Langkah awal

Admin perusahaan baru melihat lima langkah awal di dashboard: profil, kontak, produk, deal, dan tim. Tandanya dari datanya sendiri. Daftarnya hilang setelah semua selesai atau ditekan "Sembunyikan".

## Beberapa pipeline

Untuk alur yang tahapnya berbeda, misalnya penjualan baru, perpanjangan kontrak, dan kerja sama reseller. Dibuat manajer atau admin di Pengaturan > Tahap pipeline > Pipeline baru, paling banyak 10 per perusahaan. Tahapnya disalin dari pipeline yang sudah ada, lalu bisa diubah.

- Selama pipeline-nya hanya satu, tampilannya tidak berubah. Pilihan pipeline baru muncul setelah ada dua.
- Papan Pipeline menampilkan satu pipeline, dipilih di kiri atas. Yang terakhir dibuka diingat selama belum keluar.
- Memindahkan deal ke pipeline lain: buka dealnya, lalu pilih tahap di pipeline tujuannya.
- **Pipeline utama** tampil paling depan dan dipakai kalau pipeline tidak dipilih, misalnya deal dari API. Menggantinya lewat Atur pipeline > Jadikan utama.
- Formulir website dan "Buat deal" di chat bisa langsung memilih pipeline-nya.
- Dashboard, target, dan perkiraan omzet menjumlahkan semua pipeline. Untuk angka tiap pipeline, buat laporan yang dikelompokkan atau disaring menurut Pipeline.
- Pipeline tidak bisa dihapus selama masih ada deal di dalamnya, atau dipakai otomatisasi atau formulir website.

## Target dan perkiraan omzet

Halaman Target. Sales melihat miliknya sendiri; manajer dan admin melihat semua dan mengisinya lewat "Atur target", per orang per bulan, bisa untuk beberapa bulan sekaligus.

- **Sudah menang** sama dengan angka di dashboard. Dashboard juga menampilkan persen dari target untuk periode yang dipilih.
- **Perkiraan** = nilai deal berjalan dikali peluang menang tahapnya. Contoh: deal Rp 10 juta di tahap berpeluang 50% dihitung Rp 5 juta.
- **Perkiraan omzet** = sudah menang + perkiraan dari deal berjalan bulan itu.
- Deal masuk ke bulan sesuai "Perkiraan closing". Yang belum punya tanggal, atau tanggalnya lewat dari bulan sebelumnya, tidak dihitung; jumlahnya ditampilkan dengan tautan ke daftarnya.
- Peluang tiap tahap diatur di Pengaturan > Tahap pipeline. Angka awalnya hanya perkiraan umum, jadi sesuaikan dengan pengalaman perusahaan.
- Kalau anggota dikeluarkan, targetnya ikut pindah bersama deal-nya.

## Peran

| | Sales | Manajer | Admin |
|---|---|---|---|
| Kontak, deal, penawaran, tagihan, dan follow-up | miliknya | semua | semua |
| Tiket | yang ditangani dan dari kontaknya | semua | semua |
| Membuat laporan | dari data miliknya | ya, dan bisa membagikannya | ya, dan bisa membagikannya |
| Menghapus data dan menggabungkan kontak dobel | – | ya | ya |
| Menghapus pembayaran yang salah catat | – | ya | ya |
| Menyetujui harga penawaran yang melewati batas diskon | – | ya | ya |
| Mengubah dan mengimpor katalog produk, tahap pipeline, target, kolom tambahan, otomatisasi, formulir website, batas waktu tiket, batas diskon, dan balasan cepat | – | ya | ya |
| Riwayat satu data | data yang bisa dibukanya, kecuali produk | ya | ya |
| Daftar semua perubahan | – | ya | ya |
| Tim, undangan, profil perusahaan, kunci API | – | – | ya |

## Mengundang tim

Hanya admin, dari menu nama perusahaan > Undang anggota, atau Pengaturan > Anggota tim.

- **Lewat email**: beberapa alamat sekaligus (paling banyak 20), dengan peran dan pesan pribadi. Tautannya berlaku 7 hari dan hanya untuk email itu. Orang baru langsung mengisi nama dan kata sandi; yang sudah punya akun cukup masuk dan menerima.
- **Lewat tautan**: satu tautan per perusahaan untuk dibagikan ke grup kantor, berlaku 30 hari. Siapa pun yang memegangnya bisa bergabung, jadi perannya tidak bisa Admin. Email pendaftarnya tetap harus diverifikasi kalau `CRM_VERIFY_EMAIL=true`.
- Undangan yang belum diterima ada di bawah daftar anggota, dan bisa dikirim ulang atau dibatalkan.
- Yang belum menerima diingatkan otomatis lewat email setelah 3 hari, dan sekali lagi sekitar sehari sebelum kedaluwarsa. Tautannya sama dengan email pertama, dan masa berlakunya tidak bertambah. Dikirim oleh scheduler pukul 08.00-20.00 WIB; "Kirim ulang" memulai hitungannya dari awal, "Batalkan" menghentikannya.
- Yang mengundang mendapat notifikasi lonceng saat orangnya bergabung.
- Mengeluarkan anggota juga mematikan tautan undangan, supaya ia tidak bisa bergabung lagi.
- Paling banyak 50 email undangan per perusahaan dalam 24 jam, dan pesannya tidak boleh berisi tautan. Pengingat otomatis tidak ikut dihitung. Tanpa batas ini, akun coba bisa dipakai mengirim spam dari domain Anda.

## Follow-up

Halaman Follow-up berisi yang harus dikerjakan hari ini, termasuk yang terlambat. Angka merah di menu selalu terbaru.

Notifikasi lonceng saat jatuh tempo dikirim oleh scheduler. Di laptop, jalankan di jendela PowerShell kedua:

    .\crm schedule:work

## Chat WhatsApp

Memakai API resmi Meta (WhatsApp Cloud API). Tiap perusahaan menghubungkan nomornya sendiri lewat app Meta miliknya, di Pengaturan > WhatsApp; langkahnya tertulis di halaman itu. Biaya pesan ditagih Meta langsung ke perusahaan tersebut.

Mencoba di laptop: Pengaturan > WhatsApp > "Coba dengan nomor contoh". Menerima pesan sungguhan butuh alamat https, jadi baru bisa di server.

- Nomor yang dihubungkan tidak bisa lagi dipakai di aplikasi WhatsApp.
- Nomor baru otomatis menjadi kontak tanpa penanggung jawab. Semua sales melihatnya, dan yang pertama membalas menjadi penanggung jawabnya.
- Pesan bebas hanya bisa dikirim dalam 24 jam sejak pesan terakhir pelanggan. Setelah itu harus template yang disetujui Meta; template dengan gambar atau isian di tombol belum didukung.
- Foto (JPG, PNG, WebP), video MP4, PDF, Word, Excel, PowerPoint, dan TXT dikirim lewat ikon penjepit, atau ditempel dengan Ctrl+V. Paling banyak 10 berkas sekali kirim, masing-masing 16 MB; foto di atas 5 MB dikecilkan otomatis. Teksnya menjadi keterangan berkas pertama.
- **Balasan cepat** diatur di Pengaturan > Balasan cepat dan bisa dipakai semua anggota. Di chat, tekan ikon petir atau ketik `/` lalu kata kuncinya. Teksnya masuk ke kotak pesan dulu, tidak langsung terkirim. `{nama}` dan `{saya}` diganti otomatis.
- Berkas juga hanya bisa dikirim dalam 24 jam sejak pesan terakhir pelanggan. Pesan suara belum bisa dikirim dari CRM.
- Foto, video, suara, dan dokumen dari pelanggan bisa dibuka, maksimal 25 MB per berkas.
- Penawaran dikirim sebagai PDF langsung dari nomor perusahaan kalau chat-nya masih dalam 24 jam. Selain itu, WhatsApp di perangkat yang dibuka dan hanya tautannya yang terkirim.
- Perusahaan yang aksesnya tertutup tetap menerima pesan, supaya tidak ada yang hilang setelah membayar.

## Broadcast WhatsApp

Pelanggan > Broadcast, khusus manajer dan admin. Satu template yang sudah disetujui Meta dikirim ke banyak kontak sekaligus, langsung atau dijadwalkan sampai 90 hari ke depan.

- Penerima dipilih menurut tag, tahap deal, sumber, atau penanggung jawab. Untuk memilih sendiri, centang kontaknya di halaman Kontak, tekan "Beri tag", lalu pakai tag itu.
- Isian template bisa berupa nama kontak, perusahaannya, penanggung jawabnya, atau teks yang sama untuk semua, dengan pengganti kalau datanya kosong.
- Yang dilewati otomatis: tanpa nomor yang lengkap, nomor dobel, yang tidak mau dikirimi, dan yang baru dikirimi broadcast (bawaannya 7 hari).
- Daftar penerimanya dikunci saat dibuat, paling banyak 10.000 orang. Kontak yang masuk setelahnya tidak ikut.
- **Berhenti menerima**: pelanggan membalas "berhenti" atau "stop", mematikan pesan promosi di WhatsApp-nya, atau dicatat tim di halaman kontak. Berlaku untuk nomornya, jadi tetap diingat walau kontaknya dihapus atau diimpor ulang. Chat biasa tidak terpengaruh.
- Meta membatasi jumlah pelanggan per 24 jam (nomor baru: 250). Kalau penerimanya lebih banyak, sisanya dilanjutkan otomatis besoknya.
- Kalau ada masalah akun, pembayaran, atau template, broadcast berhenti dan pembuatnya mendapat lonceng. Setelah dibereskan, tekan "Lanjutkan" atau "Kirim ulang yang gagal".
- Pesan yang nasibnya tidak jelas (WhatsApp tidak menjawab, atau server mati di tengah pengiriman) tidak dikirim ulang, supaya pelanggan tidak menerimanya dua kali.
- Kalau server mati dan waktu kirimnya lewat lebih dari 3 jam, broadcast menunggu "Lanjutkan" dan tidak terkirim sendiri.
- Dikirim oleh scheduler satu per satu, bergiliran antar perusahaan. Kecepatannya tergantung jawaban Meta; kalau satu pesan butuh 0,3 detik, 1.000 pesan selesai dalam sekitar 6 menit.
- Biayanya ditagih Meta ke perusahaan pengirim. Meta mewajibkan penerima sudah setuju dihubungi, jadi pembuatnya harus mencentang pernyataan itu.
- Di Meta, aktifkan juga webhook field `user_preferences`. Dengan nomor contoh, hasilnya tiruan.

## Tiket layanan pelanggan

Pelanggan > Tiket. Setiap keluhan atau permintaan pelanggan menjadi satu tiket bernomor (T-1, T-2, dan seterusnya) dengan prioritas, penanggung jawab, dan batas waktu. Dibuat dari menu Tiket, halaman kontak, atau tombol "Buat tiket" di chat WhatsApp.

- Statusnya Baru, Dikerjakan, Menunggu pelanggan, lalu Selesai. Selama menunggu pelanggan, batas waktunya berhenti dan mundur sendiri. Begitu pelanggan membalas di WhatsApp, tiketnya kembali ke Dikerjakan.
- Batas waktu mengikuti prioritas: mendesak 4 jam, tinggi 8 jam, normal 24 jam, rendah 72 jam. Manajer dan admin mengubahnya lewat "Atur batas waktu". Dihitung siang dan malam, belum mengenal jam kerja; batas satu tiket bisa diubah sendiri.
- Semua anggota boleh menyerahkan tiket ke rekannya. Yang menangani bisa membuka dan membalas chat pelanggan itu selama tiketnya belum selesai, walau kontaknya milik orang lain.
- Lonceng berbunyi saat mendapat tiket, saat lewat batas waktu (oleh scheduler), dan saat pelanggan yang ditunggu membalas.
- Saat menyelesaikan, pelanggan bisa langsung dikabari lewat WhatsApp kalau chat-nya masih dalam 24 jam.
- Kolom tambahan bisa dipakai untuk membuat kategori tiket sendiri.
- Catatan dan riwayat tiket hanya dilihat tim, dan tidak bisa diubah.

## Kontak dobel

Tombol "Kontak dobel" di halaman Kontak, khusus manajer dan admin. Isinya kelompok kontak yang nomor telepon, email, atau namanya sama persis. Kontak dobel yang tidak ketemu di sana (misalnya salah ketik) bisa digabungkan lewat tombol "Gabungkan" di halaman kontaknya.

- Pilih kontak yang dipertahankan. Deal, penawaran, tagihan, tiket, follow-up, chat, dan tag dari kontak lainnya dipindahkan ke sana, lalu kontak lainnya dihapus.
- Isi kontak yang dipertahankan tidak ditimpa, hanya yang kosong yang dilengkapi. Nomor atau email yang berbeda disimpan di Catatan.
- Penanggung jawab deal dan lainnya tidak berubah, tetapi kontaknya mengikuti yang dipertahankan.
- Pemindahannya tidak bisa dibatalkan. Kontak yang dihapus bisa dipulihkan, tetapi dalam keadaan tanpa deal dan lainnya. Semuanya tercatat di Riwayat.
- "Bukan dobel" menyembunyikan kelompok itu sampai ada kontak lain yang ikut mirip.

## Penawaran

Buat dari halaman deal lewat tombol "Buat penawaran". Alurnya: draf, terkirim, lalu disetujui atau ditolak.

- **Katalog** ada di Penjualan > Produk: nama, satuan, dan harga. Di form penawaran, pilih dari "Ambil dari katalog" dan barisnya terisi. Baris isian awal dari deal otomatis diganti, kecuali sudah diubah. Harga di penawaran masih bisa diubah, dan penawaran lama tidak ikut berubah saat harga katalog berubah.
- Setelah dikirim, isinya terkunci. "Revisi" mengembalikannya ke draf dan mematikan tautan pelanggan.
- Kop, PPN, dan syarat awal diatur admin di Profil perusahaan (menu nama perusahaan di kiri atas).
- Tautan pelanggan memakai `APP_URL`. Selama isinya `localhost`, tautan hanya bisa dibuka di laptop ini.

### Persetujuan harga

Tombol "Batas diskon" di halaman Penawaran, khusus manajer dan admin. Penawaran dari sales dengan diskon di atas batas itu tidak bisa dikirim sebelum disetujui. Bawaannya kosong, artinya tanpa batas; isi 0 kalau semua diskon harus disetujui.

- Sales menekan "Minta persetujuan harga" dan menulis alasannya. Semua manajer dan admin mendapat lonceng, dan menu Penawaran menampilkan jumlah yang menunggu.
- Selama menunggu, isi penawaran terkunci supaya yang disetujui sama dengan yang dilihat manajer. Sales bisa membatalkan permintaannya.
- Persetujuan berlaku sampai diskon sebesar itu. Kalau persen atau rupiahnya menjadi lebih besar, harus minta lagi; kalau lebih kecil, tidak perlu.
- Manajer dan admin mengirim penawaran tanpa persetujuan. Penawaran yang sudah terkirim tidak terpengaruh kalau batasnya diganti.
- Harga satuan yang diketik di bawah katalog ikut dihitung sebagai diskon, ditambah kolom Diskon. Barang dikenali dari pilihan katalog atau dari namanya, jadi mengetik nama produknya sendiri tidak melewati batas. Harga di atas katalog tidak menutup potongan di barang lain.
- Harga pembandingnya adalah harga katalog saat barang dimasukkan. Perubahan harga katalog setelahnya tidak memengaruhi penawaran yang sudah dibuat.
- Barang yang tidak ada di katalog tidak punya harga pembanding. Kalau katalognya lengkap, nyalakan "Barang di luar katalog juga harus disetujui" di tombol "Batas diskon". Persetujuan untuk barang seperti ini hanya berlaku selama nama, jumlah, satuan, dan harganya tidak berubah.
- Pelanggan tidak melihat harga katalog atau potongannya, hanya harga akhirnya.

## Tagihan

Penjualan > Tagihan. Cara paling cepat: buka penawaran yang sudah disetujui, lalu tekan "Buat tagihan". Isinya disalin dari penawaran. Bisa juga dibuat dari halaman deal atau dari kosong. (Tagihan langganan CRM ini sendiri ada di menu Langganan.)

- **Uang muka**: pilih "Uang muka (DP)" dan isi persentasenya. Setelah itu tombol yang sama menawarkan sisanya. Jumlah yang ditagih tidak bisa melebihi nilai penawaran. Karena PPN tiap tagihan dibulatkan sendiri, jumlah semua tagihan bisa berbeda Rp 1 dari total penawarannya.
- Tagihan baru berupa draf. Setelah dikirim, isinya terkunci. "Revisi" mengembalikannya ke draf selama belum ada pembayaran.
- **Catat pembayaran** setiap ada uang masuk, boleh sebagian. Statusnya ikut berubah: belum dibayar, dibayar sebagian, lalu lunas. Salah catat dihapus oleh manajer atau admin.
- Pelanggan membuka tautannya tanpa login dan melihat sisa tagihan serta cara pembayarannya. Pembayarannya tetap lewat transfer atau cara lain di luar CRM; belum ada tombol bayar online.
- Tagihan yang lewat jatuh tempo diberi tanda merah, dihitung di menu, dan penanggung jawabnya mendapat lonceng satu kali. Pelanggan tidak dihubungi otomatis: tekan "Ingatkan lewat WhatsApp" untuk membuka pesan yang sudah terisi.
- "Batalkan tagihan" tidak menghapus nomornya. Hanya draf dan tagihan yang dibatalkan yang bisa dihapus.
- Kop, PPN, dan isi awal cara pembayaran (nomor rekening) diatur admin di Profil perusahaan.

## Otomatisasi

Pengaturan > Otomatisasi, khusus manajer dan admin, tapi berlaku untuk data semua anggota. Tiap aturan berbentuk "kalau ... maka ...", paling banyak 50 per perusahaan.

- **Kalau**: deal masuk ke suatu tahap, deal tidak pindah tahap selama beberapa hari, ada kontak baru, atau penawaran dikirim, disetujui, atau ditolak. Bisa dibatasi menurut nilai deal atau sumber kontak.
- **Maka**: buat follow-up, kirim pemberitahuan lonceng, pindahkan deal, atau beri tag pada kontaknya.
- Satu aturan satu tindakan. Untuk dua tindakan, buat dua aturan dengan "kalau" yang sama.
- "Riwayat" di tiap aturan menunjukkan apa yang dijalankan, dilewati, atau gagal selama 90 hari terakhir.
- Deal hanya dipindah maju di pipeline yang sama, atau ke pipeline lain. Yang sudah selesai tidak dipindah. Follow-up yang sama tidak dibuat dua kali selama yang lama belum dikerjakan.
- Tanpa penanggung jawab (misalnya kontak baru dari WhatsApp), follow-up dan pemberitahuannya diberikan ke admin.
- Kontak dari impor Excel tidak memicu aturan.
- Aturan deal yang diam dicek tiap jam, pukul 08.00-20.00 WIB, oleh scheduler. Aturan lain langsung jalan.

## Formulir website

Pengaturan > Formulir website, khusus manajer dan admin. Pengunjung mengisi formulir tanpa login, lalu otomatis menjadi kontak dan deal di tahap pertama pipeline yang dipilih, dan dibagi bergiliran ke sales yang dipilih. Paling banyak 20 formulir per perusahaan.

- Tombol "Pasang" memberi tautan untuk dibagikan dan kode untuk ditempel di website. Alamatnya memakai `APP_URL`, jadi di laptop hanya bisa dicoba dari laptop itu sendiri.
- Isiannya bisa dipilih, termasuk kolom tambahan kontak. Nomor WhatsApp atau email selalu ditanyakan, supaya orangnya bisa dihubungi.
- Penanggung jawabnya mendapat pemberitahuan lonceng. Otomatisasi "ada kontak baru" juga ikut jalan.
- Kontak yang sudah ada dikenali dari nomor telepon, lalu email. Datanya tidak diubah dan penanggung jawabnya tetap; isian barunya masuk ke riwayat. Deal yang masih berjalan di pipeline yang sama dipakai lagi.
- Isian robot ditahan dengan kolom jebakan, jeda waktu minimal, dan batas kiriman: 10 per menit dari satu alamat internet, 200 per jam untuk satu formulir.
- Menghapus formulir atau mematikan "Formulir dibuka" langsung menutup tautannya. Data yang sudah masuk tetap ada.

## API

Pengaturan > API, khusus admin. Untuk menyambungkan website, toko online, atau aplikasi kasir. Dokumentasi untuk programmer ada di `/dokumentasi-api` dan bisa dibuka tanpa login.

- Tiap sistem memakai kuncinya sendiri, paling banyak 10 per perusahaan. Kunci hanya tampil sekali; yang tersimpan di database hanya sidik jarinya.
- Haknya "Hanya membaca" atau "Membaca dan mengisi". Kunci membuka data semua orang di perusahaan, tidak bisa menghapus data, dan tidak bisa membuat atau mengirim penawaran dan tagihan.
- Yang tersedia: kontak, perusahaan, deal, produk, tiket, aktivitas, serta penawaran dan tagihan (baca saja).
- Kontak dengan nomor yang sudah ada tidak dibuat dua kali. Otomatisasi ikut berjalan untuk data yang masuk.
- Batasnya 120 panggilan per menit untuk tiap kunci (`CRM_API_PER_MINUTE`). Saat langganan perusahaan tertutup, API-nya ikut tertutup.
- Belum ada pemberitahuan keluar (webhook). Sistem lain mengambil perubahan dengan `updated_since`.

## Riwayat perubahan

Tombol "Riwayat" di halaman kontak, perusahaan, deal, penawaran, tagihan, dan tiket, serta di daftar produk, menampilkan siapa mengubah apa dan kapan, lengkap dengan isi sebelum dan sesudahnya. Di penawaran dan tagihan, tombolnya ada di menu titik tiga. Semua perubahan sekaligus ada di Pengaturan > Riwayat perubahan, khusus manajer dan admin, dan bisa disaring menurut orang, jenis data, kejadian, dan tanggal.

- Satu kali simpan menjadi satu catatan, termasuk perubahan barang di penawaran, pembayaran di tagihan, dan tag di kontak.
- Perubahan yang bukan dilakukan orang ditulis menurut asalnya: Otomatisasi, API, Formulir website, atau Chat WhatsApp. Impor ditulis atas nama yang mengimpor.
- Catatannya tidak bisa diubah atau dihapus dari aplikasi, dan tetap ada walau datanya dihapus atau anggotanya sudah keluar. Karena itu, isi lama yang sudah dihapus dari sebuah data masih terbaca di riwayatnya.
- Perubahan sebelum fitur ini dipasang tidak tercatat. Yang tidak dicatat: siapa yang hanya melihat data, dan perubahan pengaturan seperti peran anggota atau tahap pipeline.

## Kolom tambahan

Pengaturan > Kolom tambahan, khusus manajer dan admin. Menambah isian sendiri di kontak, perusahaan, deal, atau tiket: teks, angka, rupiah, tanggal, pilihan, atau ya/tidak. Paling banyak 30 untuk tiap jenis data.

- Muncul di form pada bagian "Info tambahan". Di tabel tersembunyi dulu; nyalakan lewat tombol kolom. Pilihan dan ya/tidak bisa dipakai untuk menyaring.
- Jenis isian tidak bisa diganti setelah dibuat. Nama kolom dan nama pilihan bisa diganti kapan saja.
- "Tampilkan" yang dimatikan hanya menyembunyikan. Menghapus kolom ikut menghapus isinya di semua data.
- "Wajib diisi" berlaku di form. Impor, chat WhatsApp, dan tombol buat cepat tetap bisa membuat data tanpa isian itu.
- Kolom tambahan kontak bisa diisi dari impor Excel. Tanggal dibaca dengan hari di depan (31/12/2026).

## Impor kontak dan produk

Tombol "Impor dari Excel" ada di halaman Kontak dan Produk. Menerima `.xlsx` dan CSV, maksimal 2.000 baris dan 5 MB; `.xls` lama harus disimpan ulang sebagai `.xlsx`.

- Kolom dicocokkan otomatis dan bisa diubah. Hasilnya diperiksa dulu, baru disimpan.
- Kontak dobel dikenali dari nomor telepon, lalu email. Bawaannya dilewati; bisa juga dipakai untuk mengisi kolom yang masih kosong.
- Produk dobel dikenali dari namanya. Bawaannya dilewati; nyalakan "Perbarui harga produk yang sudah ada" untuk mengganti harga dari daftar baru.
- Harga yang tidak jelas (misalnya `1.5` atau `120rb`) ditolak, tidak ditebak. Kolom harga beli atau modal tidak pernah dipilih otomatis.
- Baris yang tidak masuk bisa diunduh beserta alasannya selama 1 jam.
- Kontak yang diimpor sales selalu menjadi miliknya. File unggahan dihapus setelah impor berhasil.
- Impor 2.000 baris butuh sekitar 11 detik di laptop, jadi batas waktu server web minimal 60 detik.

## Email

Dikirim lewat [Resend](https://resend.com). Di `.env`:

    MAIL_MAILER=resend
    RESEND_API_KEY=re_...
    MAIL_FROM_ADDRESS="halo@domain-anda.com"

Pengirim `onboarding@resend.dev` bisa dipakai tanpa domain, tetapi hanya bisa mengirim ke email akun Resend Anda sendiri. Untuk mengirim ke orang lain, verifikasi domain di resend.com/domains. Paket gratisnya (Desember 2026) 100 email per hari untuk semua perusahaan. Percobaan: `.\crm crm:check --mail=email@anda.com`. Penyedia lain bisa lewat `MAIL_MAILER=smtp`.

Kalau di laptop muncul "SSL certificate problem", PHP-nya belum punya daftar sertifikat: isi `curl.cainfo` dan `openssl.cafile` di `.tools\php\php.ini` dengan alamat lengkap `.tools\php\cacert.pem` (salinan `ca-bundle.crt` dari Git).

Dikirim ke admin perusahaan 7 hari dan 1 hari sebelum masa aktif berakhir, saat masuk masa kelonggaran, dan saat aksesnya tertutup. Masing-masing sekali; setelah pembayaran dicatat, hitungannya mulai lagi. Perusahaan yang dinonaktifkan atau tanpa batas waktu tidak dikirimi.

Kalau `CRM_ALERT_EMAIL` diisi, alamat itu mendapat kabar setiap ada perusahaan baru dan, di server, kalau ada kesalahan. Kesalahan yang sama paling banyak sekali per jam, dan isinya hanya jenis dan tempatnya; rinciannya di log.

Bukti pembayaran langganan (PDF) diunduh admin di menu Langganan. Untuk pembayaran online, admin juga mendapat email bukti pembayaran, dan pemilik CRM mendapat email kalau ada yang perlu diperiksa.

Selain itu ada email undangan, verifikasi pendaftar, dan atur ulang kata sandi.

## Verifikasi dua langkah

Semua pengguna bisa memasangnya di menu Profil, memakai Google Authenticator atau sejenisnya. Untuk pemilik CRM wajib, kecuali `CRM_OWNER_2FA=false` (hanya untuk mencoba di laptop).

HP hilang: masuk memakai kode pemulihan, atau jalankan `php artisan crm:reset-2fa email@anda.com` di server.

## Tes

    .\crm test --parallel

Bawaannya memakai SQLite, sedangkan server memakai PostgreSQL. Sebelum memasang versi baru yang mengubah query, jalankan juga di PostgreSQL. Salinan portabelnya ada di `.tools\pgsql`:

    .tools\pgsql\bin\pg_ctl -D .tools\pgsql-data -o "-p 45440" -l .tools\pgsql.log start
    $env:DB_CONNECTION='pgsql'; $env:DB_PORT='45440'; $env:DB_USERNAME='crm'; $env:DB_DATABASE='crm_test'
    .\crm test --parallel
    .tools\pgsql\bin\pg_ctl -D .tools\pgsql-data stop

Tutup jendela PowerShell itu setelahnya, supaya pengaturan databasenya tidak terbawa ke perintah lain.

## Rilis

Langkahnya ada di [PASANG-DI-SERVER.md](../PASANG-DI-SERVER.md); sebagian besar dikerjakan `deploy/pasang.sh`. `php artisan crm:check` memeriksa apakah semua pengaturan server sudah benar.
