<?php

namespace App\Support\WhatsApp;

use RuntimeException;

/** Kegagalan WhatsApp dengan penjelasan yang bisa langsung dibaca pengguna. */
class GraphError extends RuntimeException
{
    private const TOKEN_CODES = [0, 190];

    /** @param array<string, mixed> $error isi "error" dari Meta */
    public static function from(array $error): self
    {
        $code = (int) ($error['code'] ?? -1);
        $message = (string) ($error['message'] ?? '');

        return new self(
            str_contains($message, 'appsecret_proof')
                ? 'App secret tidak cocok dengan token aksesnya. Pastikan keduanya dari app Meta yang sama.'
                : self::explain($code, $message),
            $code,
        );
    }

    public static function noAnswer(): self
    {
        return new self('WhatsApp tidak menjawab. Kalau tadi mengirim pesan, belum pasti terkirim; tanyakan dulu sebelum mengirim ulang.', -1);
    }

    public static function notUploaded(): self
    {
        return new self('Berkas gagal diunggah ke WhatsApp, jadi belum terkirim. Coba lagi.', -1);
    }

    public static function notConnected(): self
    {
        return new self('WhatsApp perusahaan belum terhubung.', -1);
    }

    public static function windowClosed(): self
    {
        return new self(self::explain(131047), 131047);
    }

    public function isTokenProblem(): bool
    {
        return in_array($this->getCode(), self::TOKEN_CODES, true);
    }

    public static function explain(int $code, string $fallback = ''): string
    {
        return match (true) {
            in_array($code, self::TOKEN_CODES, true) => 'Token akses WhatsApp sudah tidak berlaku. Admin perlu memasang token baru di Pengaturan > WhatsApp.',
            $code === 3, $code === 10, $code >= 200 && $code < 300, $code === 131005 => 'Token akses belum punya izin untuk nomor ini.',
            $code === 33 => 'Phone number ID tidak ditemukan.',
            $code === 368, $code === 131031 => 'Akun WhatsApp Business dibatasi oleh Meta. Periksa di WhatsApp Manager.',
            in_array($code, [4, 80007, 130429, 131048, 131056], true) => 'Terlalu banyak pesan dalam waktu singkat. Coba lagi beberapa menit lagi.',
            $code === 131026 => 'Tidak bisa dikirim. Nomor ini mungkin tidak memakai WhatsApp.',
            $code === 131030 => 'Nomor percobaan dari Meta hanya bisa mengirim ke nomor yang sudah didaftarkan di sana.',
            $code === 131042 => 'Meta menolak karena metode pembayaran. Periksa tagihan di WhatsApp Manager.',
            $code === 131047 => 'Sudah lebih dari 24 jam sejak pesan terakhir pelanggan. Kirim template dulu.',
            in_array($code, [131049, 130472], true) => 'Meta tidak mengirimkan pesan promosi ini ke pelanggan tersebut.',
            $code === 131053 => 'WhatsApp tidak bisa membaca berkas ini. Foto harus JPG atau PNG, dan video harus MP4 dengan format H.264.',
            $code === 133010 => 'Nomor ini belum terdaftar di Cloud API. Hubungkan ulang dan isi PIN pendaftaran nomor.',
            in_array($code, [2, 131000, 131016], true) => 'WhatsApp sedang gangguan. Coba lagi sebentar lagi.',
            default => 'WhatsApp menolak permintaan ini'.($fallback === '' ? '.' : ": {$fallback}"),
        };
    }
}
