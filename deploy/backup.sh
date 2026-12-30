#!/usr/bin/env bash
# Cadangan database harian, disimpan 14 hari. Dijalankan cron sebagai pengguna crm.
# Kalau rclone punya tujuan bernama "cadangan", salinannya ikut dikirim ke luar server.
set -euo pipefail
umask 077

dir=/var/backups/crm
file="$dir/crm-$(date +%Y%m%d-%H%M%S).dump"

pg_dump --format=custom --file="$file.sebagian" crm
pg_restore --list "$file.sebagian" > /dev/null # pastikan berkasnya utuh
mv "$file.sebagian" "$file"

if command -v rclone > /dev/null && rclone listremotes | grep -qx 'cadangan:'; then
    rclone copy "$file" cadangan:crm
    # Kebijakan privasi menjanjikan data yang dihapus tidak tinggal di salinan lebih dari 30 hari.
    rclone delete --min-age 30d --include 'crm-*.dump' cadangan:crm

    # Foto dan dokumen dari chat WhatsApp. Hanya yang baru yang dikirim.
    berkas=/var/www/crm/storage/app/private/chat
    if [ -d "$berkas" ]; then
        rclone copy "$berkas" cadangan:crm-chat
    fi

    # Perusahaan yang sudah dihapus (ditulis crm:erase). Barisnya baru dibuang kalau salinannya sudah hilang.
    daftar=/var/www/crm/storage/app/private/chat-dihapus.txt
    if [ -s "$daftar" ]; then
        # Kalau daftar ini gagal diambil, skrip berhenti dan dicoba lagi besok.
        salinan=$(rclone lsf --dirs-only cadangan:crm-chat)
        while IFS= read -r id || [ -n "$id" ]; do
            if [[ $id =~ ^[0-9]+$ ]] && grep -qx "$id/" <<< "$salinan"; then
                rclone purge "cadangan:crm-chat/$id"
            fi
        done < "$daftar"
        : > "$daftar"
    fi
fi

find "$dir" -name 'crm-*.dump*' -mtime +14 -delete
echo "Cadangan selesai: $file"
