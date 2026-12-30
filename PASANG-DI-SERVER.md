# Memasang CRM di server

Untuk satu server Ubuntu 24.04. Ganti `crm.domainanda.com` dengan domain Anda dan `IP-SERVER` dengan alamat IP server. Kalau penyedia VPS memberi nama pengguna selain `root` (misalnya `ubuntu`), ganti `root` dengan nama itu.

Perintah **(laptop)** dijalankan di PowerShell, di folder CRM. Perintah **(server)** dijalankan setelah masuk lewat `ssh root@IP-SERVER`.

## 1. Yang disiapkan

- **VPS** Ubuntu 24.04 yang masih kosong, RAM minimal 2 GB, disk minimal 20 GB, lokasi Jakarta atau Singapura.
- **Domain** dengan catatan DNS `A` untuk `crm.domainanda.com` ke IP server. Kalau memakai Cloudflare, pilih "DNS only". Pasang ini lebih dulu, karena bisa butuh waktu sampai aktif.
- **Layanan email SMTP**. Yang dicatat: host, port, username, kata sandi, dan alamat pengirim. Penyedianya juga memberi catatan DNS (SPF dan DKIM); pasang semuanya supaya email tidak masuk spam.

## 2. Amankan pintu masuk

Server baru langsung dicoba-coba oleh bot yang menebak kata sandi. Ganti kata sandi dengan kunci.

**(laptop)** Buat kunci (tekan Enter untuk semua pertanyaan) dan kirim ke server. Lewati baris pertama kalau berkas `id_ed25519` sudah ada.

    ssh-keygen -t ed25519
    Get-Content $env:USERPROFILE\.ssh\id_ed25519.pub | ssh root@IP-SERVER "mkdir -p ~/.ssh && cat >> ~/.ssh/authorized_keys"
    ssh root@IP-SERVER

Baris terakhir harus masuk **tanpa** meminta kata sandi. Kalau sudah, matikan kata sandinya **(server)**:

    echo 'PasswordAuthentication no' | sudo tee /etc/ssh/sshd_config.d/00-kunci.conf
    sudo systemctl restart ssh

Jangan tutup jendela ini dulu. Buka jendela PowerShell baru dan pastikan `ssh root@IP-SERVER` masih bisa masuk. Kalau laptop hilang, server masih bisa dibuka lewat konsol di situs penyedia VPS.

## 3. Kirim kode ke server

**(server)** Buat tempat kodenya:

    sudo apt-get update && sudo apt-get install -y git
    sudo install -d -o $USER /srv/crm.git
    git init --bare -b main /srv/crm.git

**(laptop)** Kirim kodenya. `git status` harus menjawab "nothing to commit"; kalau belum, simpan dulu dengan `git add .` dan `git commit -m "Isi perubahannya"`.

    git status
    git remote add server ssh://root@IP-SERVER/srv/crm.git
    git push server main

## 4. Pasang

**(server)**

    git --git-dir=/srv/crm.git show main:deploy/pasang.sh > ~/pasang.sh
    sudo bash ~/pasang.sh

Skrip ini menanyakan domain, nama CRM, dan pengaturan email, lalu memasang semuanya: PHP, PostgreSQL, Caddy (https otomatis), firewall, database, jadwal, dan cadangan harian. Butuh sekitar 5 sampai 10 menit. Kalau berhenti di tengah, perbaiki sebabnya lalu jalankan lagi; yang sudah jadi dilewati.

Di akhir, skrip menampilkan `APP_KEY`. **Simpan di pengelola kata sandi.** Tanpa kunci itu, verifikasi dua langkah semua akun dan sambungan WhatsApp semua perusahaan harus dipasang ulang setelah pemulihan.

Untuk mengubah pengaturan nanti:

    sudo nano /var/www/crm/.env
    sudo crm optimize && sudo systemctl restart crm-worker

`sudo crm ...` adalah singkatan dari `php artisan ...` sebagai pengguna yang benar. Jangan menjalankan `php artisan` langsung sebagai root, karena berkas yang dibuatnya tidak bisa ditulis lagi oleh CRM.

## 5. Akun pemilik

1. Daftar di `https://crm.domainanda.com/app/register` dan klik tautan verifikasi yang masuk ke email.
2. **(server)** `sudo crm crm:owner email@anda.com`
3. Buka `/pemilik`. Anda diminta memasang verifikasi dua langkah (di layar tertulis "autentikasi dua faktor"): pindai kode QR dengan Google Authenticator atau aplikasi sejenis, lalu **simpan kode pemulihannya**.
4. Sesuaikan harga di menu Paket. Harga itu juga tampil di halaman depan.
5. Buka `/ketentuan` dan `/privasi`. Pastikan nama usaha, alamat, dan emailnya benar, dan isinya sudah dibaca ahli hukum.

## 6. Periksa

**(server)**

    sudo crm crm:check --mail=email@anda.com

Semua baris harus OK dan email percobaannya masuk. Perintah ini aman dijalankan kapan saja.

Lalu coba sekali sebagai pelanggan: daftar dengan email lain, buat kontak dan penawaran, dan buka tautan penawarannya dari HP.

Pantau juga dari luar: daftarkan `https://crm.domainanda.com/up` di layanan seperti UptimeRobot. `CRM_ALERT_EMAIL` tidak bisa mengabari kalau servernya sendiri mati.

## 7. WhatsApp

Baru bisa dicoba setelah CRM punya alamat https. Masuk sebagai admin perusahaan, buka Pengaturan > WhatsApp, dan ikuti petunjuk di halaman itu. Pakai dulu nomor percobaan gratis dari Meta sebelum memindahkan nomor usaha yang sedang dipakai.

## 8. Pembayaran online

Boleh dilewati; tanpa ini pelanggan membayar lewat transfer sesuai `CRM_PAYMENT_INFO`.

1. Daftar di [midtrans.com](https://midtrans.com) dan lengkapi datanya sampai akun production disetujui. Aktifkan cara bayar yang Anda mau.
2. Di dashboard, pilih mode **Production**, lalu Settings > Access Keys. Buat Server Key dengan izin Write untuk **Snap**, **Core API**, dan **Expire transaction**, serta pilih **No expiry**. Kuncinya hanya tampil sekali.
3. Isi `/var/www/crm/.env` di server, lalu jalankan `sudo crm optimize`, `sudo systemctl restart crm-worker`, dan `sudo crm crm:check`:

       MIDTRANS_SERVER_KEY=kunci-anda
       MIDTRANS_PRODUCTION=true

4. Daftarkan satu perusahaan percobaan dan bayar sungguhan sekali. Masa aktifnya harus bertambah dalam semenit. Kalau baru bertambah sekitar 10 menit kemudian, notifikasi Midtrans tidak sampai ke server.

Alamat notifikasi (`https://crm.domainanda.com/webhook/midtrans`) dikirim otomatis di setiap tagihan, jadi tidak perlu diisi di dashboard.

## 9. Cadangan

Database dicadangkan tiap pukul 02.30 ke `/var/backups/crm` dan disimpan 14 hari. Coba sekali sekarang:

    sudo -u crm bash /var/www/crm/deploy/backup.sh

Cadangan di server yang sama ikut hilang kalau servernya rusak, jadi sebaiknya ada salinan di luar (disimpan 30 hari). Untuk mengirim salinannya ke luar, pasang `rclone` (`sudo apt install rclone`), lalu `sudo -u crm rclone config` dan beri nama tujuannya `cadangan`. Isinya data semua pelanggan, jadi pakai penyimpanan pribadi.

Foto dan dokumen dari chat WhatsApp tidak ada di cadangan database. Berkasnya di `storage/app/private/chat` dan hanya dicadangkan kalau `rclone` terpasang, ke `cadangan:crm-chat`. Untuk memulihkannya, salin kembali ke folder itu sebagai pengguna `crm`.

**Memulihkan**, coba sekali sebelum punya pelanggan. Yang ini masuk ke database terpisah, jadi aman:

    sudo ls /var/backups/crm
    sudo -u postgres createdb --owner=crm crm_uji
    sudo -u crm pg_restore --no-owner --dbname=crm_uji /var/backups/crm/NAMA-BERKAS.dump
    sudo -u crm psql crm_uji -c "select count(*) from contacts"
    sudo -u postgres dropdb crm_uji

## 10. Memasang versi baru

**(laptop)** Kirim perubahannya:

    git push server main

**(server)** Pasang:

    sudo bash /var/www/crm/deploy/update.sh

Skrip ini mencadangkan database dulu. CRM menampilkan halaman perbaikan selama prosesnya.

## Kalau ada masalah

| Gejala | Yang diperiksa |
|---|---|
| Apa pun | `sudo crm crm:check` |
| Halaman error 500 | `/var/www/crm/storage/logs/` |
| Halaman error 502 | `systemctl status php8.4-fpm` |
| https tidak jadi | DNS sudah mengarah ke server? `journalctl -u caddy -n 50` |
| Email tidak sampai | `sudo crm queue:failed`, `systemctl status crm-worker`, lalu folder spam |
| Pesan WhatsApp tidak masuk | Pengaturan > WhatsApp di akun admin perusahaan itu, lalu `systemctl status crm-worker` |
| Pembayaran online tidak masuk | `/pemilik` > Pembayaran online > tombol Periksa, lalu `storage/logs` (cari "Midtrans") |
| HP pemilik hilang | pakai kode pemulihan, atau `sudo crm crm:reset-2fa email@anda.com` |
