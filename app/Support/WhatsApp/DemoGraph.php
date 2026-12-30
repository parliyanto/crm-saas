<?php

namespace App\Support\WhatsApp;

use App\Models\Chat;
use Illuminate\Support\Str;

/** Pengganti WhatsApp untuk mencoba di laptop. Tidak ada yang benar-benar terkirim. */
class DemoGraph extends Graph
{
    public function phone(): array
    {
        return ['display_phone' => '+62 812-0000-0000', 'verified_name' => 'Nomor contoh'];
    }

    public function register(string $pin): void {}

    public function subscribe(): void {}

    public function send(Chat $chat, array $content): string
    {
        return 'demo.'.Str::ulid();
    }

    public function upload(string $path, string $mime, string $name): string
    {
        return 'demo.'.Str::ulid();
    }

    public function messagingLimit(): ?int
    {
        return 250;
    }

    public function templates(): array
    {
        return [
            [
                'name' => 'promo_akhir_bulan', 'language' => 'id', 'status' => 'APPROVED', 'category' => 'MARKETING',
                'components' => [
                    ['type' => 'BODY', 'text' => "Halo {{1}}, sampai akhir bulan ini ada {{2}} untuk semua pesanan. Balas pesan ini kalau mau pesan.\n\nBalas BERHENTI kalau tidak ingin menerima promo lagi."],
                ],
            ],
            [
                'name' => 'tindak_lanjut', 'language' => 'id', 'status' => 'APPROVED', 'category' => 'MARKETING',
                'components' => [['type' => 'BODY', 'text' => 'Halo {{1}}, kami ingin menanyakan kembali soal {{2}}. Apakah masih berminat? Terima kasih.']],
            ],
            [
                'name' => 'kabar_pesanan', 'language' => 'id', 'status' => 'APPROVED', 'category' => 'UTILITY',
                'components' => [['type' => 'BODY', 'text' => 'Halo {{1}}, pesanan Anda sudah kami proses. Balas pesan ini kalau ada pertanyaan.']],
            ],
        ];
    }
}
