# CRM

SaaS CRM multi-perusahaan. Laravel 13, Filament 5, PHP 8.4. Antarmuka berbahasa Indonesia.

## Perintah
- PHP 8.4 ada di `.tools/php` (tidak masuk git). `php` global di laptop ini masih 8.2 dan tidak cukup.
- `.\crm serve`, `.\crm migrate`, `.\crm test --parallel`
- Jangan menjalankan dua proses tes tanpa `--parallel` bersamaan: folder unggahan palsunya sama, jadi saling menghapus file.
- Format kode: `.tools/php/php.exe vendor/bin/pint`
- `README.md` adalah etalase di GitHub; penjelasan fitur ditulis di `docs/PANDUAN.md`. Gambar README ada di `docs/readme`, masing-masing dengan versi `-gelap`.

## Istilah
- **Workspace**: perusahaan pelanggan SaaS (tenant).
- **Company**: perusahaan yang dicatat sebagai pelanggan di dalam CRM.

## Aturan pemisahan data
- Semua tabel dengan `workspace_id` harus punya model yang memakai `BelongsToWorkspace`. Ada tes yang menjaganya.
- Tanpa workspace aktif, query mengembalikan hasil kosong. Di job, command, atau seeder, pakai `app(CurrentWorkspace::class)->run($workspace, ...)`.
- Foreign key ke data lain didaftarkan di `workspaceReferences()`.
- Validasi unik di form memakai `scopedUnique()`, bukan `unique()`.
- Kontak, deal, penawaran, dan tagihan: query untuk tampilan selalu lewat `visibleTo($user)`, karena sales hanya boleh melihat miliknya.
- Penawaran dan tagihan berbagi `SalesDocument` (nomor, tautan pelanggan, kunci), `DocumentForm`, `SendsDocument`, `CustomerDocument`, dan `resources/views/documents`. Perubahan di sana mengenai keduanya.
- Tagihan ke pelanggan adalah `Invoice`; tagihan langganan CRM adalah `PaymentOrder`. Pembayaran hanya lewat `recordPayment` dan `removePayment`, yang menghitung ulang `paid` dan status. Dari penawaran hanya lewat `Invoice::fromQuote()`, yang menjaga jumlahnya tidak melebihi penawaran. "Lewat jatuh tempo" bukan status, tetapi dihitung dari `due_date` (`overdue()`, `isOverdue()`).
- Hitungan penawaran dan tagihan hanya di `QuoteTotals`. Status hanya berubah lewat method di `Quote` (`markSent`, `accept`, `reject`, `revise`). Persetujuan harga juga hanya lewat `requestApproval`, `decideApproval`, dan `cancelApproval`; `markSent()` sendiri yang menolak harga yang belum disetujui, jadi jalur kirim baru wajib melewatinya. Potongan dinilai dari `Quote::reduction()` (kolom diskon ditambah harga di bawah katalog), bukan dari `discount` saja. Harga katalog tiap item (`list_price`) hanya diisi `QuoteItem` dari `Product`, tidak pernah dari kiriman form.
- Angka penjualan (dashboard dan laporan Excel) hanya dihitung di `SalesReport`; `SalesWorkbook` hanya menulis filenya. Perkiraan omzet hanya di `SalesForecast`, yang mengambil angka menang dan target dari `SalesReport`. Bulan ditulis "2026-12" (`LocalTime::month()`). `closed_at` diisi otomatis oleh `Deal`, tidak diubah dari tempat lain.
- Waktu disimpan dalam UTC. Batas "hari ini" dan jam bawaan memakai `LocalTime` (WIB), bukan `today()`.
- Command yang melintasi workspace (contoh: `crm:remind`) memproses tiap workspace di dalam `CurrentWorkspace::run()`.
- Panel pemilik (`app/Filament/Owner`) melintasi workspace: hanya boleh menampilkan jumlah, bukan isi data pelanggan.
- Perusahaan yang dinonaktifkan atau habis masa aktifnya (`Workspace::isBlocked()`) ditolak di `EnsureWorkspaceIsActive`. Command dan halaman publik baru harus menyaring sendiri dengan `Workspace::accessible()`.
- Langganan hanya berubah lewat `recordPayment()`, `recordUpgrade()`, `Payment::cancel()`, atau `setSubscription()`. Aturan status ada di dua tempat di `HasSubscription` (`status()` dan `withStatus()`); ubah keduanya.
- Production memakai PostgreSQL. Query dengan `groupBy` tidak boleh membawa `orderBy` (pakai `reorder()`), dan kolom yang bisa kosong diurutkan dengan `nulls last`. Cara menjalankan tes di PostgreSQL ada di `docs/PANDUAN.md`.
- Semua panel memakai sesi yang sama, jadi panel baru dengan login juga harus memasang `multiFactorAuthentication`.
- Email yang dikirim dari dalam transaksi harus lewat antrean (`ShouldQueue`).
- Pengaturan server baru: tambahkan ke `deploy/env.production` dan `crm:check`. Perubahan di `deploy/` diuji di Ubuntu 24.04 sungguhan (misalnya WSL) sebelum dipakai di server; `pasang.sh` harus aman dijalankan ulang.
- Kolom tanggal di SQLite tersimpan dengan jam, jadi query hanya memakai `>=` dan `<`, bukan `<=` atau `=`.
- Undangan: orang masuk ke workspace hanya lewat `Workspace::admit()` (menjaga kuota dan membersihkan undangan emailnya). `InviteLink` tidak boleh memberi peran admin, dan dimatikan saat anggota dikeluarkan. Email yang isinya dari pengguna memakai tampilan sendiri di `resources/views/mail`, bukan markdown bawaan Laravel, karena markdown mengubah nama menjadi tautan.
- Halaman publik (`/undangan`, `/gabung`, `/penawaran`, `/tagihan`, `/formulir`) mencari data dengan token, lalu menjalankan sisanya di dalam `CurrentWorkspace::run()`.
- WhatsApp: panggilan ke Meta hanya lewat `Graph`, mengirim lewat `Messenger`, pesan masuk lewat `Inbox` (harus aman diulang, karena Meta mengirim ulang). Kegagalan selalu berupa `GraphError` yang pesannya siap dibaca pengguna.
- Broadcast: pesan massal hanya dikirim `BroadcastSender` (dari `crm:broadcast`), status broadcast hanya berubah lewat method di `Broadcast`, dan penerimanya hanya dipilih lewat `Audience`. Satu nomor tidak boleh dikirimi dua kali: penerima ditandai `Sending` sebelum diserahkan ke Meta, dan yang nasibnya tidak jelas tidak diulang. Pesannya tidak mengambil alih chat dan tidak menghapus tanda menunggu balasan.
- Kode kesalahan Meta dikelompokkan di `GraphError` (mengenai penerima, akun, atau gangguan sementara). Kode baru dimasukkan ke salah satunya, karena menentukan apakah broadcast berhenti.
- Yang tidak mau dikirimi broadcast dicatat per nomor telepon di `BroadcastOptOut`, bukan di kontak, dan hanya ditulis lewat `add()` dan `remove()`.
- Pengirim WhatsApp bisa tanpa nomor telepon. Kenali lewat `wa_user_id`, baru `wa_id`.
- Berkas yang dikirim dari chat selalu lewat `Attachment`, yang membaca jenisnya dari isi, bukan nama. Batas unggahan ada di tiga tempat: `Attachment`, `config/livewire.php`, dan `deploy/php-crm.conf`.
- Berkas dari chat hanya disajikan lewat `ChatMediaController`, tidak pernah lewat folder publik.
- Pembayaran online: tagihan (`PaymentOrder`) hanya dibuat dan diubah lewat `Checkout`, panggilan ke Midtrans hanya lewat `Midtrans`. Uang dianggap masuk hanya dari jawaban API status, tidak pernah dari isi notifikasi atau alamat kembali. `check()` harus aman diulang.
- Naik paket disimpan sebagai pembayaran dengan `months` = `Payment::UPGRADE`. Biayanya hanya dihitung di `Workspace::upgradeCost()`.
- Kunci sandbox dan halaman bayar contoh tidak boleh memperpanjang langganan di production (`Midtrans::make()`).
- Midtrans memisahkan Signature Secret Key dari Server Key sejak 28 Oktober 2026. Tanda tangan notifikasi sengaja tidak dipakai karena statusnya selalu ditanyakan ulang.
- Isi modal Filament tidak ada di `assertSee`; di tes pakai `assertMountedActionModalSee`.
- Impor dari file: halaman mewarisi `ImportPage`, aturannya mewarisi `Importer`. Harga dari file hanya dibaca lewat `Rupiah::fromText()`, bukan `Rupiah::parse()` (yang hanya untuk kolom form).
- Otomatisasi: kejadian dilaporkan dari model lewat `AutomationRunner::fire()` dan dijalankan setelah transaksi selesai. Pekerjaan massal (impor, pemindahan data) dibungkus `AutomationRunner::mute()`. Kejadian yang memicu pindah tahap tidak boleh berasal dari pindah tahap, supaya tidak berputar (`AutomationTrigger::actions()`). `stage_changed_at` diisi otomatis oleh `Deal`.
- Ketentuan dan kebijakan privasi (`resources/views/site`) harus sesuai kenyataan. Kalau fitur baru mengirim data ke pihak lain, menyimpan jenis data baru, atau mengubah lama penyimpanan, perbarui halamannya beserta `Legal::VERSION`.
- Penghapusan perusahaan hanya lewat `CanBeErased` (`requestDeletion`, `cancelDeletion`, `erase`). Tabel dengan `workspace_id` ikut terhapus otomatis; berkas atau data tanpa kolom itu harus ditambahkan sendiri di `erase()`. Data baru milik pelanggan juga ditambahkan ke `WorkspaceExport`.
- Email kesalahan (`ErrorAlert`) tidak boleh memuat pesan aslinya, karena bisa berisi data pelanggan.
- Formulir website: tanpa sesi dan CSRF karena dibuka di iframe website lain, jadi rutenya di `routes/webhook.php` dan `/formulir/*` dikecualikan dari `X-Frame-Options` di `deploy/Caddyfile`. Isiannya dari siapa saja: hanya diproses lewat `WebFormSubmission`, dan tidak pernah mengubah data kontak yang sudah ada.
- Tiket: status, batas waktu, riwayat, dan pemberitahuannya diurus kejadian di model `Ticket`, jadi ubah lewat `update()`, bukan query massal. Hak melihat chat (`Chat::visibleTo`) ikut dari tiket yang belum selesai.
- Laporan buatan sendiri: `reports.config` diisi pengguna, jadi nama kolomnya hanya boleh dipakai lewat daftar di `ReportFields`, tidak pernah langsung ke SQL. Hitungannya hanya di `ReportResult`, yang selalu memakai `visibleTo` dari pembukanya. Data baru yang ingin bisa dilaporkan cukup ditambah di `ReportFields`. File Excel mewarisi `Workbook`.
- API (`routes/api.php`, `app/Http/Controllers/Api`): kolom, saringan, dan contoh tiap data ditulis sekali di controllernya, dan halaman `/dokumentasi-api` dibuat dari sana. Menambah kolom berarti mengisi `fields()`, `rules()`, `present()`, dan `EXAMPLE`; `ApiTest` menjaga keempatnya cocok. Kolom atau saringan yang tidak dikenal harus ditolak, bukan diabaikan. Bentuk jawaban yang sudah dipakai pelanggan tidak boleh diubah; tambahkan kolom baru saja.
- Riwayat perubahan: ditulis hanya oleh `ChangeLog`, otomatis dari model yang memakai `RecordsHistory`. Kolom baru di model itu harus masuk konstanta `HISTORY` (ada tes yang menjaganya); kolom angka bulat di sana dianggap rupiah. Query massal (`->update()` pada builder) tidak menjalankan kejadian model, jadi harus melapor sendiri, contohnya `ChangeLog::transferring()`. Jalur baru yang mengubah data tanpa pengguna dibungkus `ChangeLog::as('Asalnya', ...)`.
- Pipeline: tiap perusahaan punya minimal satu `Pipeline`, dan `stages.position` hanya berarti di dalam pipeline yang sama. Daftar tahap diambil lewat `Stage::ordered()`, `Stage::options()` (pilihan form), atau `Stage::labels()` (nama untuk ditampilkan), tahap awal deal baru lewat `Pipeline::firstStageId()`, dan tahap menang atau gagal dicari di pipeline deal itu sendiri. Nama pipeline hanya ditampilkan kalau `Pipeline::hasSeveral()`.
- Tabel baru yang punya `contact_id` harus ikut dipindah di `ContactMerger` (`ContactMergeTest` menjaganya).
- Jangan memberi nama aksi Filament yang method `{nama}Action`-nya sudah ada di Filament, misalnya `resolve`.
- Kolom tambahan: nilainya di kolom JSON `custom` dengan kunci `CustomField::key()`. Mengisi `custom` selalu digabung dengan isi lama (`HasCustomFields`), dan `null` menghapus. Tampilan form dan tabel hanya lewat `App\Filament\Support\CustomFields`; nilai dari file lewat `CustomField::fromText()`.
- Method Livewire yang dipanggil browser harus diberi `#[Exposed]`.
