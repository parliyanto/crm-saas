@php
    use App\Support\Rupiah;

    $brand = config('app.name');
    $trial = config('crm.trial_days');
    $register = filament()->getPanel('app')->getRegistrationUrl();
@endphp
<x-site-page wide :title="$brand.': catat pelanggan, penawaran, dan tagihan di satu tempat'"
    description="CRM berbahasa Indonesia untuk tim penjualan: pipeline, follow-up, chat WhatsApp, penawaran, tagihan, dan laporan. Coba gratis {{ $trial }} hari.">
    <x-slot:head>
        <style>
            section { padding-block: clamp(3rem, 2rem + 4vw, 5.5rem); scroll-margin-top: 1rem; }
            .band { background: var(--band); }
            .hero { padding-block: clamp(2rem, 1.5rem + 3vw, 4.5rem) 0; }
            .hero h1 { max-width: 24ch; }
            .lead { max-width: 56ch; font-size: 1.1875rem; color: var(--muted); }
            .cta { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem 1.25rem; }
            .cta p { margin: 0; }
            .shot { display: block; width: 100%; height: auto; border: 1px solid var(--line); border-radius: .75rem; background: #fff; }
            .hero .shot { margin-top: clamp(2rem, 1rem + 3vw, 3.5rem); border-bottom: 0; border-radius: .75rem .75rem 0 0; }
            .show { display: grid; grid-template-columns: minmax(0, 5fr) minmax(0, 7fr); align-items: center; gap: 2rem 4rem; }
            .show + .show { margin-top: clamp(3rem, 2rem + 3vw, 5rem); }
            .show ul { margin: 0; padding-left: 1.25rem; }
            .show li { margin-bottom: .375rem; }
            .list { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 17rem), 1fr)); gap: 1.75rem 2.5rem; margin: 2rem 0 0; }
            .list p { margin: 0; color: var(--muted); }
            .plans { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 17rem), 22rem)); gap: 1.25rem; margin-block: 2rem 1.5rem; }
            .plan { display: flex; flex-direction: column; align-items: start; padding: 1.5rem; border: 1px solid var(--line); border-radius: .75rem; background: var(--bg); }
            .plan p { margin-bottom: .5rem; }
            .plan .price { font-size: 1.875rem; font-weight: 700; line-height: 1.2; letter-spacing: -.01em; }
            .plan .btn { margin-top: auto; }
            .plan .price + p { margin-bottom: 1.25rem; }
            .faq { width: min(46rem, 100%); }
            .faq details p { max-width: 65ch; color: var(--muted); }
            @media (max-width: 52rem) { .show { grid-template-columns: minmax(0, 1fr); } }
        </style>
    </x-slot:head>

    <section class="hero">
        <div class="wrap">
            <h1>Tidak ada lagi calon pelanggan yang lupa dihubungi</h1>
            <p class="lead">{{ $brand }} mencatat kontak, percakapan WhatsApp, penawaran, dan tagihan tim Anda di satu tempat. Anda selalu tahu siapa yang harus dihubungi hari ini dan berapa nilai yang sedang berjalan.</p>
            <div class="cta">
                <a class="btn" href="{{ $register }}">Coba gratis {{ $trial }} hari</a>
                <p class="muted">Tanpa kartu kredit. Tidak ada perpanjangan otomatis.</p>
            </div>
            <img class="shot" src="{{ asset('images/papan-pipeline.webp') }}" width="1600" height="843" alt="Papan pipeline: deal tersusun dalam kolom tahap, dari prospek baru sampai negosiasi, beserta nilainya.">
        </div>
    </section>

    <section class="band" id="fitur">
        <div class="wrap">
            <div class="show">
                <div>
                    <h2>Chat WhatsApp milik perusahaan, bukan milik satu HP</h2>
                    <p>Hubungkan nomor usaha Anda lewat API resmi Meta. Semua percakapan tersimpan dan bisa dilanjutkan rekan lain.</p>
                    <ul>
                        <li>Nomor baru otomatis menjadi kontak</li>
                        <li>Balasan cepat, foto, dan dokumen</li>
                        <li>Broadcast ke banyak kontak dengan template resmi</li>
                    </ul>
                </div>
                <img class="shot" loading="lazy" src="{{ asset('images/chat.webp') }}" width="880" height="546" alt="Halaman chat WhatsApp dengan daftar percakapan di kiri dan isi pesan di kanan.">
            </div>
            <div class="show">
                <div>
                    <h2>Dari penawaran sampai lunas</h2>
                    <p>Buat penawaran dari katalog produk, kirim sebagai PDF atau tautan, lalu ubah menjadi tagihan dengan satu tombol.</p>
                    <ul>
                        <li>Pelanggan membuka dokumennya tanpa login</li>
                        <li>Diskon di atas batas harus disetujui manajer</li>
                        <li>Uang muka, pembayaran sebagian, dan tanda lewat jatuh tempo</li>
                    </ul>
                </div>
                <img class="shot" loading="lazy" src="{{ asset('images/penawaran.webp') }}" width="880" height="546" alt="Penawaran dengan rincian barang, PPN, dan total yang siap dikirim ke pelanggan.">
            </div>
            <div class="show">
                <div>
                    <h2>Angka penjualan tanpa menyusun rekap</h2>
                    <p>Omzet, target, dan perkiraan bulan ini dihitung dari deal yang sudah tercatat. Laporan lain bisa Anda susun sendiri.</p>
                    <ul>
                        <li>Per orang, per sumber prospek, atau per tahap</li>
                        <li>Target bulanan tiap sales</li>
                        <li>Semuanya bisa diunduh ke Excel</li>
                    </ul>
                </div>
                <img class="shot" loading="lazy" src="{{ asset('images/dashboard.webp') }}" width="880" height="546" alt="Dashboard berisi nilai deal yang menang, deal berjalan, dan follow-up yang terlambat.">
            </div>
        </div>
    </section>

    <section>
        <div class="wrap">
            <h2>Yang juga sudah termasuk</h2>
            <div class="list">
                <div><h3>Follow-up</h3><p>Jadwal telepon, rapat, dan tugas, dengan pengingat saat waktunya tiba.</p></div>
                <div><h3>Formulir website</h3><p>Isian dari website Anda langsung menjadi kontak dan deal, dibagi bergiliran ke sales.</p></div>
                <div><h3>Tiket layanan</h3><p>Keluhan pelanggan punya nomor, penanggung jawab, dan batas waktu.</p></div>
                <div><h3>Otomatisasi</h3><p>Aturan "kalau ini, maka itu" untuk membuat follow-up, memberi tag, atau memindahkan deal.</p></div>
                <div><h3>Peran dan riwayat</h3><p>Sales hanya melihat datanya sendiri. Setiap perubahan tercatat siapa dan kapan.</p></div>
                <div><h3>Kolom dan pipeline sendiri</h3><p>Sesuaikan isian dan tahap penjualan dengan cara kerja perusahaan Anda.</p></div>
                <div><h3>Impor dari Excel</h3><p>Pindahkan kontak dan produk yang sudah ada. Data dobel dikenali otomatis.</p></div>
                <div><h3>API</h3><p>Sambungkan toko online atau sistem lain. <a href="{{ route('api.docs') }}">Lihat dokumentasinya</a>.</p></div>
            </div>
        </div>
    </section>

    <section class="band" id="harga">
        <div class="wrap">
            <h2>Harga</h2>
            <p>Semua paket berisi semua fitur. Bedanya hanya jumlah pengguna.</p>
            @if ($plans->isNotEmpty())
                <div class="plans">
                    @foreach ($plans as $plan)
                        <div class="plan">
                            <h3>{{ $plan->name }}</h3>
                            @if ($plan->description)
                                <p class="muted">{{ $plan->description }}</p>
                            @endif
                            <p class="price">{{ Rupiah::format($plan->price) }}</p>
                            <p>per bulan untuk satu perusahaan<br>{{ $plan->userLimitLabel() }}</p>
                            <a class="btn" href="{{ $register }}">Coba gratis</a>
                        </div>
                    @endforeach
                </div>
            @endif
            <p class="muted">Masa coba {{ $trial }} hari dengan semua fitur. Biaya pesan WhatsApp ditagih terpisah oleh Meta.{{ $plans->isEmpty() && config('crm.support_contact') ? ' Untuk harga, hubungi '.config('crm.support_contact').'.' : '' }}</p>
        </div>
    </section>

    <section>
        <div class="wrap">
            <div class="faq">
                <h2>Pertanyaan yang sering muncul</h2>
                <details><summary>Apa yang terjadi setelah masa coba habis?</summary><p>CRM tertutup sampai Anda memilih paket. Datanya tetap tersimpan, jadi bisa langsung dilanjutkan setelah membayar.</p></details>
                <details><summary>Apakah harus memakai WhatsApp?</summary><p>Tidak. Semua fitur lain tetap berjalan. Kalau ingin menghubungkannya, Anda butuh nomor khusus dan akun WhatsApp Cloud API dari Meta. Nomor yang dihubungkan tidak bisa lagi dipakai di aplikasi WhatsApp.</p></details>
                <details><summary>Bisakah memindahkan data dari Excel?</summary><p>Bisa, untuk kontak dan produk. Kolomnya dicocokkan otomatis, dan hasilnya diperiksa dulu sebelum disimpan.</p></details>
                <details><summary>Apakah data saya bisa diambil lagi?</summary><p>Bisa. Admin dapat mengunduh semua data perusahaan kapan saja selama aksesnya aktif, atau menghapusnya sekaligus.</p></details>
                <details><summary>Apakah ada kontrak jangka panjang?</summary><p>Tidak. Anda membayar untuk jangka waktu yang dipilih, dan tidak ada penarikan otomatis.</p></details>
            </div>
        </div>
    </section>

    <section class="band">
        <div class="wrap">
            <h2>Mulai dengan data Anda sendiri</h2>
            <div class="cta">
                <a class="btn" href="{{ $register }}">Buat akun gratis</a>
                @if (config('crm.support_contact'))
                    <p class="muted">Ada pertanyaan? {{ config('crm.support_contact') }}</p>
                @endif
            </div>
        </div>
    </section>
</x-site-page>
