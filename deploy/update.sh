#!/usr/bin/env bash
# Memasang versi terbaru dari Git: sudo bash /var/www/crm/deploy/update.sh
set -Eeuo pipefail

app=/var/www/crm
as_crm() { sudo -u crm -H "$@"; }
artisan() { as_crm php8.4 artisan "$@"; }

gagal() {
    echo
    echo "GAGAL. CRM mungkin masih dalam mode perbaikan. Setelah masalahnya beres, jalankan ulang skrip ini."
}

# Dibungkus fungsi supaya tetap utuh walau git pull mengganti berkas ini.
main() {
    [ "$(id -u)" = 0 ] || { echo "Jalankan dengan sudo."; exit 1; }
    trap gagal ERR
    cd "$app"

    as_crm bash deploy/backup.sh
    as_crm git fetch
    artisan down --retry=30 --render=errors::503
    as_crm git merge --ff-only
    as_crm composer install --no-dev --optimize-autoloader --no-interaction
    artisan migrate --force
    artisan optimize
    systemctl reload php8.4-fpm
    artisan up
    artisan queue:restart
    echo "Versi terbaru terpasang."
}

main "$@"
exit
