#!/usr/bin/env bash
# Memasang CRM di server Ubuntu 24.04 yang masih kosong. Petunjuknya di PASANG-DI-SERVER.md.
# Aman dijalankan ulang kalau berhenti di tengah: yang sudah jadi tidak diulang atau ditimpa.
#
# Jawabannya bisa juga diberikan lewat variabel, misalnya: DOMAIN=crm.contoh.com sudo -E bash pasang.sh
set -Eeuo pipefail

repo=/srv/crm.git
app=/var/www/crm
backups=/var/backups/crm
env="$app/.env"

langkah() { printf '\n\033[1m== %s\033[0m\n' "$*"; }
berhenti() { printf '\n%s\n' "$*" >&2; exit 1; }
as_crm() { (cd "$app" && sudo -u crm -H "$@"); }
artisan() { as_crm php8.4 artisan "$@"; }

gagal() {
    printf '\nBERHENTI di baris %s. Pesan kesalahannya ada di atas.\n' "$1" >&2
    printf 'Setelah dibereskan, jalankan lagi skrip ini. Bagian yang sudah selesai akan dilewati.\n' >&2
}

# tanya NAMA_VARIABEL "Pertanyaan" [wajib]
tanya() {
    local nama=$1 teks=$2 wajib=${3:-} jawab=${!1:-}

    while [ -z "$jawab" ]; do
        read -rp "$teks: " jawab || berhenti "Tidak ada jawaban untuk: $teks"
        [ -n "$wajib" ] || break
    done

    printf -v "$nama" '%s' "$jawab"
}

# Mengisi satu baris .env. Tanda kutip, garis miring terbalik, dan $ di kata sandi tetap utuh.
isi() {
    local nilai=${2//\\/\\\\}
    nilai=${nilai//\"/\\\"}
    nilai=${nilai//\$/\\\$}
    KUNCI=$1 NILAI=$nilai awk '
        BEGIN { kunci = ENVIRON["KUNCI"]; nilai = ENVIRON["NILAI"] }
        index($0, kunci "=") == 1 { print kunci "=\"" nilai "\""; next }
        { print }
    ' "$env" > "$env.baru"
    cat "$env.baru" > "$env" # bukan mv, supaya pemilik dan izinnya tetap
    rm "$env.baru"
}

periksa_server() {
    [ "$(id -u)" = 0 ] || berhenti "Jalankan dengan sudo."
    # shellcheck source=/dev/null
    . /etc/os-release
    [ "$ID $VERSION_ID" = "ubuntu 24.04" ] || berhenti "Skrip ini untuk Ubuntu 24.04, sedangkan server ini $PRETTY_NAME."
    git --git-dir="$repo" rev-parse --verify --quiet main > /dev/null ||
        berhenti "Kode CRM belum ada di $repo. Kirim dulu dari laptop: git push server main"
}

tanya_pengaturan() {
    langkah "Pengaturan"
    echo "Yang bertanda * wajib. Sisanya boleh dikosongkan dulu (tekan Enter) dan diisi nanti di $env"
    echo

    tanya DOMAIN "* Alamat CRM, contoh crm.usahaanda.com" wajib
    DOMAIN=${DOMAIN#http*://}
    DOMAIN=${DOMAIN%%/*}
    [[ $DOMAIN =~ ^([a-zA-Z0-9]([a-zA-Z0-9-]*[a-zA-Z0-9])?\.)+[a-zA-Z]{2,}$ ]] || berhenti "\"$DOMAIN\" bukan alamat yang benar."

    tanya NAMA "* Nama CRM yang dilihat pelanggan" wajib
    tanya BANTUAN "Kontak bantuan, contoh WhatsApp 0812-3456-7890"
    tanya USAHA "Nama usaha Anda, tampil di ketentuan layanan (boleh nama sendiri)"
    tanya ALAMAT "Alamat usaha"
    tanya EMAIL_USAHA "Email usaha yang bisa dihubungi pelanggan"
    tanya EMAIL_ANDA "Email Anda sendiri, untuk kabar kesalahan server dan pendaftar baru"
    tanya CARA_BAYAR "Cara pelanggan membayar, contoh Transfer ke BCA 123456 a.n. Budi"
    tanya KUNCI_RESEND "Kunci API Resend untuk mengirim email, diawali re_ (tampil di layar)"

    if [ -n "$KUNCI_RESEND" ]; then
        tanya EMAIL_PENGIRIM "* Alamat pengirim di domain yang sudah diverifikasi di Resend, contoh halo@usahaanda.com" wajib
    else
        tanya SMTP_HOST "Tidak memakai Resend? Server email lain (SMTP host)"
    fi

    if [ -n "${SMTP_HOST:-}" ]; then
        tanya SMTP_PORT "* Port email, biasanya 587" wajib
        tanya SMTP_USER "* Username email" wajib
        tanya SMTP_PASS "* Kata sandi email (tampil di layar)" wajib
        tanya EMAIL_PENGIRIM "* Alamat pengirim, contoh halo@usahaanda.com" wajib
    fi
}

pasang_program() {
    langkah "Memasang program (beberapa menit)"
    export DEBIAN_FRONTEND=noninteractive NEEDRESTART_MODE=a
    timedatectl set-timezone Asia/Jakarta

    apt-get update -q
    apt-get install -qy software-properties-common ca-certificates curl gnupg
    [ -n "$(find /etc/apt/sources.list.d -name 'ondrej-ubuntu-php*' -print -quit)" ] || add-apt-repository -y ppa:ondrej/php

    if [ ! -s /etc/apt/sources.list.d/caddy-stable.list ]; then
        curl -1sSfL https://dl.cloudsmith.io/public/caddy/stable/gpg.key | gpg --dearmor --yes -o /usr/share/keyrings/caddy-stable-archive-keyring.gpg
        curl -1sSfL https://dl.cloudsmith.io/public/caddy/stable/debian.deb.txt -o /etc/apt/sources.list.d/caddy-stable.list
        chmod o+r /usr/share/keyrings/caddy-stable-archive-keyring.gpg /etc/apt/sources.list.d/caddy-stable.list
    fi

    apt-get update -q
    apt-get install -qy caddy postgresql git unzip cron ufw php8.4-{fpm,cli,pgsql,intl,mbstring,xml,curl,zip,gd,bcmath}
    update-alternatives --set php /usr/bin/php8.4 > /dev/null

    if ! command -v composer > /dev/null; then
        local pemasang
        pemasang=$(mktemp)
        curl -sSfL https://getcomposer.org/installer -o "$pemasang"
        [ "$(curl -sSfL https://composer.github.io/installer.sig)" = "$(sha384sum "$pemasang" | cut -d' ' -f1)" ] ||
            berhenti "Berkas pemasang Composer tidak cocok dengan tanda tangannya. Coba lagi nanti."
        php8.4 "$pemasang" --quiet --install-dir=/usr/local/bin --filename=composer
        rm "$pemasang"
    fi
}

tambah_swap() {
    # Server 1-2 GB bisa kehabisan memori saat composer atau impor besar berjalan.
    if [ "$(awk '/MemTotal/ {print $2}' /proc/meminfo)" -lt 3000000 ] && [ -z "$(swapon --noheadings)" ]; then
        langkah "Menambah swap 2 GB"
        [ -f /swapfile ] || fallocate -l 2G /swapfile
        chmod 600 /swapfile
        mkswap /swapfile > /dev/null
        swapon /swapfile
        grep -q '^/swapfile ' /etc/fstab || echo '/swapfile none swap sw 0 0' >> /etc/fstab
    fi
}

pasang_firewall() {
    langkah "Firewall"
    # Port SSH yang sedang dipakai dibuka lebih dulu, supaya Anda tidak terkunci di luar.
    local port
    for port in 22 $(sshd -T 2> /dev/null | awk '$1 == "port" {print $2}') $(awk '{print $4}' <<< "${SSH_CONNECTION:-}"); do
        ufw allow "$port/tcp" > /dev/null
    done
    ufw allow 80,443/tcp > /dev/null
    ufw --force enable
}

siapkan_kode() {
    langkah "Mengambil kode"
    id crm > /dev/null 2>&1 || adduser --quiet --system --group --shell /bin/bash --home /home/crm crm
    install -d -o crm -g crm "$app"
    install -d -o crm -g crm -m 700 "$backups"

    # Pemilik $repo adalah akun SSH Anda, bukan crm; git menolaknya kalau tidak diizinkan di sini.
    git config --system --get-all safe.directory 2> /dev/null | grep -qx "$repo" || git config --system --add safe.directory "$repo"
    [ -d "$app/.git" ] || as_crm git clone --quiet --branch main "$repo" .
}

siapkan_env() {
    [ -f "$env" ] && return

    langkah "Database dan pengaturan"
    # Ditulis ke berkas sementara dulu. .env baru ada setelah semuanya selesai.
    local tujuan=$env env="$env.sementara" sandi
    umask 077
    sandi=$(openssl rand -hex 24)
    install -o crm -g crm -m 600 "$app/deploy/env.production" "$env"
    isi APP_NAME "$NAMA"
    isi APP_URL "https://$DOMAIN"
    isi DB_PASSWORD "$sandi"
    isi CRM_SUPPORT_CONTACT "$BANTUAN"
    isi CRM_BUSINESS_NAME "$USAHA"
    isi CRM_BUSINESS_ADDRESS "$ALAMAT"
    isi CRM_BUSINESS_EMAIL "$EMAIL_USAHA"
    isi CRM_ALERT_EMAIL "$EMAIL_ANDA"
    isi CRM_PAYMENT_INFO "$CARA_BAYAR"

    if [ -n "$KUNCI_RESEND" ]; then
        isi RESEND_API_KEY "$KUNCI_RESEND"
        isi MAIL_FROM_ADDRESS "$EMAIL_PENGIRIM"
    elif [ -n "${SMTP_HOST:-}" ]; then
        isi MAIL_MAILER smtp
        isi MAIL_HOST "$SMTP_HOST"
        isi MAIL_PORT "$SMTP_PORT"
        isi MAIL_USERNAME "$SMTP_USER"
        isi MAIL_PASSWORD "$SMTP_PASS"
        isi MAIL_FROM_ADDRESS "$EMAIL_PENGIRIM"
        [ "$SMTP_PORT" != 465 ] || isi MAIL_SCHEME smtps
    fi

    cd /
    [ "$(sudo -u postgres psql -tAc "select 1 from pg_roles where rolname = 'crm'")" = 1 ] || sudo -u postgres createuser crm
    sudo -u postgres psql -q <<< "alter role crm password '$sandi'"
    [ "$(sudo -u postgres psql -tAc "select 1 from pg_database where datname = 'crm'")" = 1 ] || sudo -u postgres createdb --owner=crm crm
    mv "$env" "$tujuan"
    umask 022
}

siapkan_aplikasi() {
    langkah "Memasang CRM"
    as_crm composer install --no-dev --optimize-autoloader --no-interaction --no-progress
    grep -q '^APP_KEY=base64:' "$env" || artisan key:generate --force
    artisan migrate --force
    artisan optimize
}

nyalakan() {
    langkah "Menyalakan layanan"
    # Dibaca dari .env, supaya tetap benar saat skrip dijalankan ulang.
    DOMAIN=$(sed -n 's|^APP_URL="\?https://\([^"/]*\).*|\1|p' "$env")

    # Perintah singkat: "sudo crm crm:check" menjalankan artisan sebagai pengguna yang benar.
    cat > /usr/local/bin/crm <<- 'EOF'
	#!/usr/bin/env bash
	cd /var/www/crm && exec sudo -u crm -H php8.4 artisan "$@"
	EOF
    chmod 755 /usr/local/bin/crm

    cp "$app/deploy/php-crm.conf" /etc/php/8.4/fpm/pool.d/crm.conf
    cp "$app/deploy/crm-worker.service" /etc/systemd/system/
    install -m 644 "$app/deploy/crm.cron" /etc/cron.d/crm
    sed "s/GANTI-domain-anda/$DOMAIN/" "$app/deploy/Caddyfile" > /etc/caddy/Caddyfile

    systemctl daemon-reload
    systemctl enable --quiet php8.4-fpm caddy crm-worker cron postgresql
    systemctl restart php8.4-fpm crm-worker caddy
    systemctl start cron
}

selesai() {
    langkah "Memeriksa https://$DOMAIN"
    local i
    for i in $(seq 12); do
        if curl -sSf -o /dev/null --max-time 10 "https://$DOMAIN/app/login" 2> /tmp/crm-https; then
            echo "CRM sudah bisa dibuka di https://$DOMAIN"
            i=ok
            break
        fi
        sleep 5
    done

    if [ "$i" != ok ]; then
        cat /tmp/crm-https
        echo "Belum bisa dibuka lewat https. Biasanya DNS $DOMAIN belum mengarah ke server ini."
        echo "Setelah DNS benar, sertifikatnya dibuat sendiri. Sebabnya bisa dilihat dengan: journalctl -u caddy -n 50"
    fi

    cat <<- EOF

	Terpasang. Langkah berikutnya:
	  1. Salin baris ini ke pengelola kata sandi Anda. Tanpa kunci ini, cadangan tidak bisa dipulihkan utuh:
	     $(grep '^APP_KEY=' "$env")
	  2. Daftar di https://$DOMAIN/app/register dan buka tautan verifikasi di email Anda.
	  3. Jadikan akun itu pemilik:  sudo crm crm:owner email@anda.com
	  4. Periksa semuanya:          sudo crm crm:check --mail=email@anda.com
	EOF
}

main() {
    trap 'gagal $LINENO' ERR
    periksa_server
    [ -f "$env" ] || tanya_pengaturan
    pasang_program
    tambah_swap
    pasang_firewall
    siapkan_kode
    siapkan_env
    siapkan_aplikasi
    nyalakan
    selesai
}

main
exit
