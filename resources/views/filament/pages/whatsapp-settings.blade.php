@php
    $time = fn ($value): string => $value->timezone(config('crm.timezone'))->translatedFormat('j M Y, H.i');
@endphp

<x-filament-panels::page>
    <style>
        .wa { --line: var(--gray-200); --card: #fff; --text: var(--gray-950); --muted: var(--gray-600); --ok: var(--success-700); --bad: var(--danger-600); display: grid; gap: 1rem; color: var(--text); min-width: 0; font-size: .875rem; line-height: 1.55; }
        .dark .wa { --line: var(--gray-700); --card: var(--gray-900); --text: #fff; --muted: var(--gray-400); --ok: var(--success-400); --bad: var(--danger-400); }
        .wa-card { padding: 1.125rem 1.25rem; background: var(--card); border: 1px solid var(--line); border-radius: .75rem; min-width: 0; }
        .wa-card h2 { margin: 0 0 .75rem; font-size: .9375rem; font-weight: 600; }
        .wa-card h2:not(:first-child) { margin-top: 1.25rem; }
        .wa-facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 14rem), 1fr)); gap: 1rem; margin: 0; }
        .wa-facts dt { font-size: .8125rem; color: var(--muted); }
        .wa-facts dd { margin: .125rem 0 0; font-weight: 600; overflow-wrap: anywhere; }
        .wa-ok { color: var(--ok); }
        .wa-bad { color: var(--bad); }
        .wa ol, .wa ul { margin: 0; padding-left: 1.25rem; max-width: 46rem; }
        .wa ol { list-style: decimal; }
        .wa ul { list-style: disc; }
        .wa li { margin-bottom: .5rem; }
        .wa a { text-decoration: underline; text-underline-offset: 3px; }
        .wa-copy { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem .75rem; margin: .375rem 0; }
        .wa-copy code { padding: .25rem .5rem; border: 1px solid var(--line); border-radius: .375rem; font-size: .8125rem; overflow-wrap: anywhere; }
    </style>

    <div class="wa">
        @if ($connection)
            <section class="wa-card">
                <dl class="wa-facts">
                    <div><dt>Nomor</dt><dd>{{ $connection->display_phone ?? '–' }}</dd></div>
                    <div><dt>Nama yang dilihat pelanggan</dt><dd>{{ $connection->verified_name ?? '–' }}</dd></div>
                    <div>
                        <dt>Mengirim pesan</dt>
                        <dd @class([$connection->token_error ? 'wa-bad' : 'wa-ok'])>{{ $connection->token_error ?? 'Siap' }}</dd>
                    </div>
                    <div>
                        <dt>Menerima pesan</dt>
                        <dd @class([$connection->hasWrongSecret() ? 'wa-bad' : ($connection->received_at || $connection->isDemo() ? 'wa-ok' : '')])>
                            @if ($connection->isDemo()) Siap (nomor contoh)
                            @elseif ($connection->hasWrongSecret()) App secret salah, jadi pesan masuk ditolak
                            @elseif ($connection->received_at) Siap, terakhir {{ $time($connection->received_at) }}
                            @elseif ($connection->verified_at) Alamat terpasang, menunggu pesan pertama
                            @else Alamat webhook belum dipasang di Meta
                            @endif
                        </dd>
                    </div>
                </dl>
            </section>
        @endif

        @if ($connection && ! $connection->isDemo())
            <section class="wa-card">
                <h2>Pasang alamat webhook di Meta</h2>
                @unless ($isPublic)
                    <p class="wa-bad" style="margin-bottom: .75rem">CRM ini belum berjalan di alamat https, jadi Meta belum bisa mengirim pesan ke sini. Langkah ini bisa dilakukan setelah CRM terpasang di server.</p>
                @endunless
                <ol>
                    <li>Buka app Anda di <a href="https://developers.facebook.com/apps" target="_blank" rel="noopener">developers.facebook.com/apps</a>, lalu masuk ke WhatsApp > Configuration.</li>
                    <li>Isi <b>Callback URL</b> dan <b>Verify token</b>, lalu simpan:
                        @foreach (['alamat' => $connection->webhookUrl(), 'verify token' => $connection->verify_token] as $label => $value)
                            <div class="wa-copy" x-data="{ copied: false }">
                                <code>{{ $value }}</code>
                                <x-filament::link tag="button" x-on:click="navigator.clipboard.writeText({{ \Illuminate\Support\Js::from($value) }}).then(() => { copied = true; setTimeout(() => copied = false, 2000) })">
                                    <span x-text="copied ? 'Tersalin' : 'Salin {{ $label }}'">Salin {{ $label }}</span>
                                </x-filament::link>
                            </div>
                        @endforeach
                    </li>
                    <li>Di daftar webhook fields, aktifkan <b>messages</b> dan <b>user_preferences</b>. Yang kedua memberi tahu CRM kalau pelanggan mematikan pesan promosi, supaya tidak dikirimi broadcast lagi.</li>
                    <li>Kirim pesan ke nomor perusahaan dari HP lain. Pesannya harus muncul di menu Chat WhatsApp.</li>
                </ol>
            </section>
        @endif

        @if (! $connection)
            <section class="wa-card">
                <h2>Sebelum mulai</h2>
                <ul>
                    <li>CRM memakai API resmi dari Meta (WhatsApp Cloud API).</li>
                    <li><b>Nomor yang dihubungkan tidak bisa lagi dibuka di aplikasi WhatsApp atau WhatsApp Business.</b> Pakai nomor baru, atau hapus dulu akun WhatsApp di nomor lama. Riwayat chat lamanya tidak ikut pindah.</li>
                    <li>Biaya pesan ditagih Meta langsung ke perusahaan Anda. Setiap nomor mendapat 1.000 balasan gratis per bulan; setelah itu, dan untuk template, dihitung per pesan. <a href="https://business.whatsapp.com/products/platform-pricing" target="_blank" rel="noopener">Lihat tarif terbaru</a></li>
                    <li>Pasang metode pembayaran di WhatsApp Manager. Tanpa itu, balasan berhenti terkirim setelah jatah gratisnya habis.</li>
                </ul>

                <h2>Menyiapkan app Meta</h2>
                <ol>
                    <li>Buka <a href="https://developers.facebook.com/apps" target="_blank" rel="noopener">developers.facebook.com/apps</a>, buat app baru, dan pilih "Connect with customers through WhatsApp".</li>
                    <li>Di <b>API Setup</b>, tambahkan nomor perusahaan. Salin <b>Phone number ID</b> dan <b>WhatsApp Business Account ID</b> (kadang tertulis Messaging account ID).</li>
                    <li>Di <a href="https://business.facebook.com/latest/settings" target="_blank" rel="noopener">Business Settings</a> > System users, buat pengguna sistem. Beri akses penuh ke app dan akun WhatsApp tadi, lalu buat <b>token akses</b> dengan izin business_management, whatsapp_business_messaging, dan whatsapp_business_management. Kalau token punya masa berlaku, catat tanggalnya.</li>
                    <li>Di App settings > Basic, salin <b>App secret</b>.</li>
                    <li>Kembali ke halaman ini, tekan <b>Hubungkan nomor</b>, dan isi semuanya.</li>
                </ol>
            </section>
        @endif
    </div>
</x-filament-panels::page>
