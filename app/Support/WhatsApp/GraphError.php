<?php

namespace App\Support\WhatsApp;

use RuntimeException;

/** Kegagalan WhatsApp dengan penjelasan yang bisa langsung dibaca pengguna. */
class GraphError extends RuntimeException
{
    private const TOKEN_CODES = [0, 190];

    /** Tidak ada kepastian apakah pesannya terkirim. */
    private const UNCERTAIN = -1;

    private const UNREACHABLE = -2;

    /** Pelanggan mematikan pesan promosi dari perusahaan ini. */
    public const OPTED_OUT = 131050;

    /** Hanya mengenai satu penerima; yang lain tetap bisa dikirimi. 131066 menggantikan 131049 mulai Maret 2027. */
    private const RECIPIENT_CODES = [130403, 130472, 131021, 131026, 131030, 131049, self::OPTED_OUT, 131066];

    /** Masalah akun, nomor, atau template: mengirim ke orang lain juga akan gagal. */
    private const ACCOUNT_CODES = [...self::TOKEN_CODES, 3, 10, 33, 368, 131005, 131031, 131042, 131048, 131063, 131064, 132000, 132001, 132007, 132015, 132016, 133010];

    /** Akan pulih sendiri. */
    private const BUSY_CODES = [self::UNREACHABLE, 1, 2, 4, 80007, 130429, 131016, 131057];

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

    /** Sambungannya tidak pernah jadi, jadi pasti belum terkirim. */
    public static function unreachable(): self
    {
        return new self('WhatsApp tidak bisa dihubungi. Periksa koneksi internet, lalu coba lagi.', self::UNREACHABLE);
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

    public function isAboutRecipient(): bool
    {
        return in_array($this->getCode(), self::RECIPIENT_CODES, true);
    }

    public function isAboutAccount(): bool
    {
        return in_array($this->getCode(), self::ACCOUNT_CODES, true) || ($this->getCode() >= 200 && $this->getCode() < 300);
    }

    public function isBusy(): bool
    {
        return in_array($this->getCode(), self::BUSY_CODES, true);
    }

    public function isUncertain(): bool
    {
        return $this->getCode() === self::UNCERTAIN;
    }

    public static function explain(int $code, string $fallback = ''): string
    {
        return match (true) {
            in_array($code, self::TOKEN_CODES, true) => 'Token akses WhatsApp sudah tidak berlaku. Admin perlu memasang token baru di Pengaturan > WhatsApp.',
            $code === 3, $code === 10, $code >= 200 && $code < 300, $code === 131005 => 'Token akses belum punya izin untuk nomor ini.',
            $code === 33 => 'Phone number ID tidak ditemukan.',
            $code === 368, $code === 131031 => 'Akun WhatsApp Business dibatasi oleh Meta. Periksa di WhatsApp Manager.',
            in_array($code, [4, 80007, 130429, 131056], true) => 'Terlalu banyak pesan dalam waktu singkat. Coba lagi beberapa menit lagi.',
            $code === 131026 => 'Tidak bisa dikirim. Nomor ini mungkin tidak memakai WhatsApp.',
            $code === 131048 => 'Meta membatasi nomor perusahaan karena banyak pesannya diblokir atau dilaporkan. Periksa kualitas nomor di WhatsApp Manager.',
            $code === 130403 => 'Pelanggan ini memblokir nomor perusahaan.',
            $code === self::OPTED_OUT => 'Pelanggan ini mematikan pesan promosi dari perusahaan Anda di WhatsApp.',
            $code === 131063 => 'Pesan promosi dimatikan di akun WhatsApp Business Anda. Periksa di WhatsApp Manager.',
            $code === 131064 => 'Meta membatasi akun ini karena kategori templatenya tidak sesuai. Periksa di WhatsApp Manager.',
            $code === 132001 => 'Template ini tidak ada atau belum disetujui Meta.',
            $code === 132007 => 'Isi template ini melanggar aturan Meta.',
            $code === 132015 => 'Meta menjeda template ini karena banyak pelanggan tidak menyukainya.',
            $code === 132016 => 'Meta mematikan template ini. Buat template baru di WhatsApp Manager.',
            in_array($code, [132000, 132012], true) => 'Isian template tidak sesuai dengan yang diminta Meta.',
            $code === 131030 => 'Nomor percobaan dari Meta hanya bisa mengirim ke nomor yang sudah didaftarkan di sana.',
            $code === 131042 => 'Meta menolak karena metode pembayaran. Periksa tagihan di WhatsApp Manager.',
            $code === 131047 => 'Sudah lebih dari 24 jam sejak pesan terakhir pelanggan. Kirim template dulu.',
            in_array($code, [131049, 130472, 131066], true) => 'Meta tidak mengirimkan pesan promosi ini ke pelanggan tersebut.',
            $code === 131053 => 'WhatsApp tidak bisa membaca berkas ini. Foto harus JPG atau PNG, dan video harus MP4 dengan format H.264.',
            $code === 133010 => 'Nomor ini belum terdaftar di Cloud API. Hubungkan ulang dan isi PIN pendaftaran nomor.',
            in_array($code, [1, 2, 131000, 131016, 131057], true) => 'WhatsApp sedang gangguan. Coba lagi sebentar lagi.',
            default => 'WhatsApp menolak permintaan ini'.($fallback === '' ? '.' : ": {$fallback}"),
        };
    }
}
