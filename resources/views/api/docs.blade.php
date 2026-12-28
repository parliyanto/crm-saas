@php
    $json = fn (mixed $data): string => json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $company = config('app.name');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dokumentasi API · {{ $company }}</title>
    <style>
        :root { color-scheme: light dark; --bg: #f7f9f9; --paper: #fff; --ink: #1b2429; --muted: #56646b; --line: #d9e0e3; --accent: #0f766e; --code: #eef2f3; }
        @media (prefers-color-scheme: dark) { :root { --bg: #0f1416; --paper: #171d20; --ink: #e7edef; --muted: #9fb0b7; --line: #2b363b; --accent: #5eead4; --code: #0b0f11; } }
        * { box-sizing: border-box; }
        html { scroll-padding-top: 1rem; }
        body { margin: 0; font: 16px/1.6 system-ui, sans-serif; background: var(--bg); color: var(--ink); }
        .shell { display: grid; grid-template-columns: 14rem minmax(0, 1fr); gap: 2.5rem; max-width: 72rem; margin: 0 auto; padding: 2rem 1.25rem 4rem; }
        nav { position: sticky; top: 1.5rem; align-self: start; font-size: .9375rem; }
        nav a { display: block; padding: .25rem 0; color: var(--muted); text-decoration: none; }
        nav a:hover { color: var(--accent); }
        nav b { display: block; margin: 1rem 0 .25rem; font-size: .8125rem; }
        a { color: var(--accent); }
        :focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
        h1 { margin: 0 0 .5rem; font-size: 1.75rem; line-height: 1.25; text-wrap: balance; }
        h2 { margin: 3rem 0 .75rem; padding-top: 1.5rem; border-top: 1px solid var(--line); font-size: 1.3rem; }
        h3 { margin: 1.5rem 0 .5rem; font-size: 1rem; }
        p, li { max-width: 68ch; }
        code { font: .875em/1.5 ui-monospace, Consolas, monospace; }
        :not(pre) > code { padding: .1em .35em; background: var(--code); border-radius: 4px; overflow-wrap: anywhere; }
        pre { margin: .75rem 0; padding: .875rem 1rem; overflow-x: auto; background: var(--code); border: 1px solid var(--line); border-radius: 8px; }
        .wide { overflow-x: auto; background: var(--paper); border: 1px solid var(--line); border-radius: 8px; }
        table { width: 100%; border-collapse: collapse; font-size: .9375rem; }
        th, td { padding: .5rem .875rem; text-align: left; vertical-align: top; border-top: 1px solid var(--line); }
        thead th { border-top: 0; font-size: .8125rem; color: var(--muted); font-weight: 600; }
        tbody th { font-weight: 400; white-space: nowrap; }
        ul.calls { margin: .5rem 0; padding: 0; list-style: none; }
        ul.calls code { font-weight: 600; }
        ul.calls span { color: var(--muted); }
        @media (max-width: 48rem) { .shell { grid-template-columns: minmax(0, 1fr); gap: 1rem; } nav { position: static; display: flex; flex-wrap: wrap; gap: 0 1rem; } nav b { display: none; } }
    </style>
</head>
<body>
<div class="shell">
    <nav aria-label="Isi">
        <a href="#mulai">Mulai</a>
        <a href="#membaca">Membaca data</a>
        <a href="#mengisi">Mengisi data</a>
        <a href="#galat">Kalau gagal</a>
        <a href="#rujukan">Daftar rujukan</a>
        <b>Data</b>
        @foreach ($resources as $resource) <a href="#{{ $resource::PATH }}">{{ $resource::TITLE }}</a> @endforeach
    </nav>

    <main>
        <h1>Dokumentasi API</h1>
        <p>Untuk menyambungkan website, toko online, aplikasi kasir, atau sistem lain ke CRM. Semua jawaban dalam bentuk JSON.</p>

        <h2 id="mulai">Mulai</h2>
        <ol>
            <li>Admin perusahaan membuat kunci di CRM, menu <b>Pengaturan &gt; API</b>. Kunci hanya tampil sekali.</li>
            <li>Kirim kuncinya di setiap panggilan, lewat header <code>Authorization</code>.</li>
            <li>Coba dengan panggilan ini. Kalau benar, jawabannya nama perusahaan Anda.</li>
        </ol>
<pre><code>curl {{ $base }}/me \
  -H "Authorization: Bearer crm_xxxxxxxx"</code></pre>
        <p>Panggil hanya dari server. Kunci yang ditaruh di JavaScript website atau aplikasi HP bisa dibaca siapa saja, dan panggilan langsung dari browser memang ditolak. Untuk formulir di website, pakai <b>Formulir website</b> di CRM; itu tidak perlu kunci.</p>
        <p>Batasnya {{ $limit }} panggilan per menit untuk tiap kunci.</p>

        <h2 id="membaca">Membaca data</h2>
        <p>Daftar dikirim per halaman, yang terbaru dulu. Selama <code>next</code> berisi alamat, panggil alamat itu apa adanya untuk halaman berikutnya. Kalau <code>null</code>, semuanya sudah terambil.</p>
<pre><code>curl "{{ $base }}/contacts?phone=081234567890" \
  -H "Authorization: Bearer crm_xxxxxxxx"

{"data": [{"id": 15, "name": "Rina Wijaya", ...}], "next": null}</code></pre>
        <p>Saringan ini ada di semua data:</p>
        <div class="wide"><table>
            <thead><tr><th scope="col">Saringan</th><th scope="col">Arti</th></tr></thead>
            <tbody>
                <tr><th scope="row"><code>per_page</code></th><td>Jumlah per halaman, 1 sampai 100. Bawaannya 50.</td></tr>
                <tr><th scope="row"><code>updated_since</code></th><td>Hanya yang dibuat atau diubah sejak waktu ini, dari yang terlama. Contoh: <code>2026-12-28T10:00:00Z</code>. Pakai ini untuk menyamakan data secara berkala, dan mundurkan waktunya beberapa menit dari pengambilan terakhir. Satu data bisa muncul dua kali, jadi cocokkan dengan <code>id</code>. Data yang dihapus tidak ikut dilaporkan.</td></tr>
            </tbody>
        </table></div>
        <p>Waktu ditulis ISO 8601. Tanpa zona waktu, dianggap waktu {{ config('crm.timezone') }}.</p>

        <h2 id="mengisi">Mengisi data</h2>
        <p>Kuncinya harus berhak <b>Membaca dan mengisi</b>. Pakai <code>POST</code> untuk menambah dan <code>PATCH</code> untuk mengubah. Saat mengubah, kirim hanya kolom yang ingin diganti. Isi dengan <code>null</code> untuk mengosongkan. Menghapus data tidak tersedia lewat API.</p>
<pre><code>curl -X POST {{ $base }}/contacts \
  -H "Authorization: Bearer crm_xxxxxxxx" \
  -H "Content-Type: application/json" \
  -H "Idempotency-Key: pesanan-10023" \
  -d '{"name": "Rina Wijaya", "phone": "0812 3456 7890", "source": "website", "tags": ["Toko online"]}'</code></pre>
        <p><b>Supaya tidak dobel.</b> Kalau jaringan putus sebelum jawabannya sampai, ulangi dengan <code>Idempotency-Key</code> yang sama. Selama 24 jam, datanya tidak dibuat lagi dan Anda mendapat jawaban yang pertama. Pakai nilai yang berbeda untuk tiap data, misalnya nomor pesanan.</p>
        <p><b>Kolom tambahan</b> dikirim di <code>custom</code> dengan <code>key</code> dari <code>GET /custom-fields</code>. Pilihan ditulis dengan namanya, ya/tidak sebagai <code>true</code> atau <code>false</code>, dan tanggal sebagai <code>2026-12-31</code>. Kolom yang tidak disebutkan tidak berubah.</p>
        <p>Aturan di menu Otomatisasi ikut berjalan untuk data yang masuk lewat API.</p>

        <h2 id="galat">Kalau gagal</h2>
        <p>Jawabannya selalu berisi <code>message</code>. Untuk isian yang salah, <code>errors</code> menyebutkan kolomnya.</p>
<pre><code>{"message": "Ada isian yang belum benar.", "errors": {"phone": ["Format phone tidak valid."]}}</code></pre>
        <div class="wide"><table>
            <thead><tr><th scope="col">Kode</th><th scope="col">Arti</th></tr></thead>
            <tbody>
                <tr><th scope="row"><code>400</code></th><td>JSON-nya tidak bisa dibaca.</td></tr>
                <tr><th scope="row"><code>401</code></th><td>Kuncinya tidak dikirim, salah, atau sudah dimatikan.</td></tr>
                <tr><th scope="row"><code>403</code></th><td>Kuncinya hanya boleh membaca, atau langganan perusahaan sedang tertutup.</td></tr>
                <tr><th scope="row"><code>404</code></th><td>Data tidak ada, sudah dihapus, atau alamatnya salah.</td></tr>
                <tr><th scope="row"><code>409</code></th><td>Kontaknya sudah ada, atau permintaan yang sama masih diproses.</td></tr>
                <tr><th scope="row"><code>422</code></th><td>Ada isian atau saringan yang salah, termasuk nama kolom yang tidak dikenal.</td></tr>
                <tr><th scope="row"><code>429</code></th><td>Terlalu sering. Tunggu sebanyak detik di header <code>Retry-After</code>.</td></tr>
                <tr><th scope="row"><code>500</code></th><td>Kesalahan di sistem kami. Aman diulang dengan <code>Idempotency-Key</code> yang sama.</td></tr>
            </tbody>
        </table></div>

        <h2 id="rujukan">Daftar rujukan</h2>
        <p>Dikirim lengkap tanpa halaman dan tanpa saringan.</p>
        <div class="wide"><table>
            <thead><tr><th scope="col">Panggilan</th><th scope="col">Isi</th></tr></thead>
            <tbody>
                @foreach ($references as $path => $description)
                    <tr><th scope="row"><code>GET /{{ $path }}</code></th><td>{{ $description }}</td></tr>
                @endforeach
            </tbody>
        </table></div>

        @foreach ($resources as $resource)
            <h2 id="{{ $resource::PATH }}">{{ $resource::TITLE }}</h2>
            @if ($resource::NOTE) <p>{{ $resource::NOTE }}</p> @endif
            <ul class="calls">
                <li><code>GET /{{ $resource::PATH }}</code> <span>daftar</span></li>
                <li><code>GET /{{ $resource::PATH }}/{id}</code> <span>satu data</span></li>
                @if (in_array('store', $resource::METHODS, true)) <li><code>POST /{{ $resource::PATH }}</code> <span>menambah</span></li> @endif
                @if (in_array('update', $resource::METHODS, true)) <li><code>PATCH /{{ $resource::PATH }}/{id}</code> <span>mengubah</span></li> @endif
            </ul>

            <h3>Saringan</h3>
            <div class="wide"><table>
                <tbody>
                    @foreach ($resource::filters() as $name => $filter)
                        <tr><th scope="row"><code>{{ $name }}</code></th><td>{{ $filter[0] }}</td></tr>
                    @endforeach
                </tbody>
            </table></div>

            @if ($resource::fields())
                <h3>Kolom yang bisa diisi</h3>
                <div class="wide"><table>
                    <tbody>
                        @foreach ($resource::fields() as $name => $description)
                            <tr><th scope="row"><code>{{ $name }}</code></th><td>{{ $description }}</td></tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif

            <h3>Contoh isi</h3>
<pre><code>{{ $json($resource::EXAMPLE) }}</code></pre>
        @endforeach
    </main>
</div>
</body>
</html>
