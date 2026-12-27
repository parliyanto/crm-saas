# Memasang CRM di server

Untuk satu server Ubuntu 24.04. Ganti `crm.domainanda.com` dengan domain Anda. Semua perintah dijalankan di server lewat SSH, kecuali yang ditandai **(laptop)**.

## 1. Yang disiapkan

- **VPS** Ubuntu 24.04, RAM minimal 2 GB, lokasi Jakarta atau Singapura.
- **Domain** dengan catatan DNS `A` untuk `crm.domainanda.com` ke IP server. Kalau memakai Cloudflare, pilih "DNS only".
- **Layanan email SMTP**. Penyedianya akan memberi catatan DNS (SPF dan DKIM); pasang semuanya supaya email tidak masuk spam.
- **Repositori Git privat**, misalnya di GitHub.

## 2. Kirim kode ke Git **(laptop)**

Di folder CRM (repositorinya sudah dibuat, tinggal disambungkan):

    git status
    git remote add origin git@github.com:AKUN/crm.git
    git push -u origin main

`git status` harus menjawab "nothing to commit". Kalau masih ada perubahan, simpan dulu dengan `git add .` dan `git commit -m "Isi perubahannya"`.

## 3. Pasang program

    sudo timedatectl set-timezone Asia/Jakarta
    sudo add-apt-repository -y ppa:ondrej/php
    sudo apt install -y debian-keyring debian-archive-keyring apt-transport-https curl
    curl -1sLf https://dl.cloudsmith.io/public/caddy/stable/gpg.key | sudo gpg --dearmor -o /usr/share/keyrings/caddy-stable-archive-keyring.gpg
    curl -1sLf https://dl.cloudsmith.io/public/caddy/stable/debian.deb.txt | sudo tee /etc/apt/sources.list.d/caddy-stable.list
    sudo chmod o+r /usr/share/keyrings/caddy-stable-archive-keyring.gpg /etc/apt/sources.list.d/caddy-stable.list
    sudo apt update
    sudo apt install -y caddy postgresql git unzip composer php8.4-{fpm,cli,pgsql,intl,mbstring,xml,curl,zip,gd,bcmath}
    sudo update-alternatives --set php /usr/bin/php8.4

    sudo ufw allow OpenSSH
    sudo ufw allow 80,443/tcp
    sudo ufw enable

## 4. Pengguna dan database

    sudo adduser --system --group --shell /bin/bash --home /home/crm crm
    sudo install -d -o crm -g crm /var/www/crm
    sudo install -d -o crm -g crm -m 700 /var/backups/crm

    openssl rand -hex 24
    sudo -u postgres createuser --pwprompt crm
    sudo -u postgres createdb --owner=crm crm

Tempel hasil `openssl` saat diminta kata sandi, dan simpan untuk langkah 5.

## 5. Ambil dan atur kode

Buat kunci agar server bisa membaca repositori, lalu tambahkan isinya di GitHub: Settings > Deploy keys (tanpa akses tulis).

    sudo -u crm ssh-keygen -t ed25519 -N "" -f /home/crm/.ssh/id_ed25519
    sudo cat /home/crm/.ssh/id_ed25519.pub

Masuk sebagai pengguna `crm`:

    sudo -iu crm
    git clone git@github.com:AKUN/crm.git /var/www/crm
    cd /var/www/crm
    cp deploy/env.production .env
    chmod 600 .env
    nano .env

Isi semua yang bertanda GANTI, `CRM_SUPPORT_CONTACT`, dan `CRM_PAYMENT_INFO`. Lalu:

    composer install --no-dev --optimize-autoloader
    php artisan key:generate --force
    php artisan migrate --force
    php artisan optimize
    exit

Simpan isi `APP_KEY` dari `.env` di pengelola kata sandi. Tanpa kunci itu, verifikasi dua langkah semua akun dan sambungan WhatsApp semua perusahaan harus dipasang ulang setelah pemulihan.

Setiap kali `.env` diubah, jalankan `php artisan optimize` lagi sebagai pengguna `crm`, lalu `sudo systemctl restart crm-worker`.

## 6. Nyalakan

    cd /var/www/crm
    sudo cp deploy/php-crm.conf /etc/php/8.4/fpm/pool.d/crm.conf
    sudo cp deploy/crm-worker.service /etc/systemd/system/
    sudo cp deploy/crm.cron /etc/cron.d/crm
    sudo sed 's/GANTI-domain-anda/crm.domainanda.com/' deploy/Caddyfile | sudo tee /etc/caddy/Caddyfile

    sudo systemctl restart php8.4-fpm
    sudo systemctl enable --now crm-worker
    sudo systemctl reload caddy

Buka `https://crm.domainanda.com`; halaman login harus muncul.

## 7. Akun pemilik

1. Daftar di `https://crm.domainanda.com/app/register` dan klik tautan verifikasi yang masuk ke email.
2. Di server:

       sudo -iu crm
       cd /var/www/crm
       php artisan crm:owner email@anda.com

3. Buka `/pemilik`. Anda diminta memasang verifikasi dua langkah (di layar tertulis "autentikasi dua faktor"): pindai kode QR dengan Google Authenticator atau aplikasi sejenis, lalu **simpan kode pemulihannya**.
4. Sesuaikan harga di menu Paket.

## 8. Periksa

    php artisan crm:check --mail=email@anda.com

Semua baris harus OK dan email percobaannya masuk. Perintah ini aman dijalankan kapan saja.

Lalu coba sekali sebagai pelanggan: daftar dengan email lain, buat kontak dan penawaran, dan buka tautan penawarannya dari HP.

## 9. Pembayaran online

Boleh dilewati; tanpa ini pelanggan membayar lewat transfer sesuai `CRM_PAYMENT_INFO`.

1. Daftar di [midtrans.com](https://midtrans.com) dan lengkapi datanya sampai akun production disetujui. Aktifkan cara bayar yang Anda mau.
2. Di dashboard, pilih mode **Production**, lalu Settings > Access Keys. Buat Server Key dengan izin Write untuk **Snap**, **Core API**, dan **Expire transaction**, serta pilih **No expiry**. Kuncinya hanya tampil sekali.
3. Isi `.env` di server, lalu jalankan `php artisan optimize`, `sudo systemctl restart crm-worker`, dan `php artisan crm:check`:

       MIDTRANS_SERVER_KEY=kunci-anda
       MIDTRANS_PRODUCTION=true

4. Daftarkan satu perusahaan percobaan dan bayar sungguhan sekali. Masa aktifnya harus bertambah dalam semenit. Kalau baru bertambah sekitar 10 menit kemudian, notifikasi Midtrans tidak sampai ke server.

Alamat notifikasi (`https://crm.domainanda.com/webhook/midtrans`) dikirim otomatis di setiap tagihan, jadi tidak perlu diisi di dashboard.

## 10. Cadangan

Database dicadangkan tiap pukul 02.30 ke `/var/backups/crm` dan disimpan 14 hari. Coba sekali sekarang:

    sudo -u crm bash /var/www/crm/deploy/backup.sh

Cadangan di server yang sama ikut hilang kalau servernya rusak. Untuk mengirim salinannya ke luar, pasang `rclone` (`sudo apt install rclone`), lalu `sudo -u crm rclone config` dan beri nama tujuannya `cadangan`. Isinya data semua pelanggan, jadi pakai penyimpanan pribadi.

Foto dan dokumen dari chat WhatsApp tidak ada di cadangan database. Berkasnya di `storage/app/private/chat` dan hanya dicadangkan kalau `rclone` terpasang, ke `cadangan:crm-chat`. Untuk memulihkannya, salin kembali ke folder itu sebagai pengguna `crm`.

**Memulihkan**, coba sekali sebelum punya pelanggan. Yang ini masuk ke database terpisah, jadi aman:

    sudo -u postgres createdb --owner=crm crm_uji
    sudo -u crm pg_restore --no-owner --dbname=crm_uji /var/backups/crm/NAMA-BERKAS.dump
    sudo -u crm psql crm_uji -c "select count(*) from contacts"
    sudo -u postgres dropdb crm_uji

## 11. Memasang versi baru

Kirim perubahan ke Git dari laptop, lalu di server:

    sudo bash /var/www/crm/deploy/update.sh

Skrip ini mencadangkan database dulu. CRM menampilkan halaman perbaikan selama prosesnya.

## Kalau ada masalah

| Gejala | Yang diperiksa |
|---|---|
| Apa pun | `php artisan crm:check` |
| Halaman error 500 | `/var/www/crm/storage/logs/` |
| Halaman error 502 | `systemctl status php8.4-fpm` |
| https tidak jadi | DNS sudah mengarah ke server? `journalctl -u caddy -n 50` |
| Email tidak sampai | `php artisan queue:failed`, `systemctl status crm-worker`, lalu folder spam |
| Pesan WhatsApp tidak masuk | Pengaturan > WhatsApp di akun admin perusahaan itu, lalu `systemctl status crm-worker` |
| Pembayaran online tidak masuk | `/pemilik` > Pembayaran online > tombol Periksa, lalu `storage/logs` (cari "Midtrans") |
| HP pemilik hilang | pakai kode pemulihan, atau `php artisan crm:reset-2fa email@anda.com` |
