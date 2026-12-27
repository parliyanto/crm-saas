<?php

namespace App\Support;

class Rupiah
{
    /** Harga terbesar yang diterima di form dan impor. */
    public const MAX = 999_999_999_999;

    public static function format(int|float|string|null $amount): string
    {
        return 'Rp '.number_format((float) $amount, 0, ',', '.');
    }

    /** Bentuk ringkas untuk grafik: 118500000 menjadi "118,5 jt". */
    public static function short(int $amount): string
    {
        [$divisor, $unit] = match (true) {
            $amount >= 1_000_000_000_000 => [1_000_000_000_000, ' T'],
            $amount >= 1_000_000_000 => [1_000_000_000, ' M'],
            $amount >= 1_000_000 => [1_000_000, ' jt'],
            $amount >= 1_000 => [1_000, ' rb'],
            default => [1, ''],
        };
        $value = round($amount / $divisor, 1);

        return number_format($value, fmod($value, 1.0) === 0.0 ? 0 : 1, ',', '.').$unit;
    }

    /** Membaca isi kolom uang di form: "1.500.000" menjadi 1500000. */
    public static function parse(int|string|null $input): int
    {
        return (int) preg_replace('/\D/', '', (string) $input);
    }

    /**
     * Membaca harga dari file orang lain: "Rp 12.500", "12,500.00", "12500", atau "12.500,-".
     * Mengembalikan null bila maksudnya tidak jelas, daripada menebak harga yang salah.
     */
    public static function fromText(string $text): ?int
    {
        $text = preg_replace(['/\s+/u', '/^(rp|idr)\.?/i', '/[.,]-+$/'], '', trim($text));

        $number = match (true) {
            // Titik atau koma yang diikuti tepat tiga angka adalah pemisah ribuan.
            (bool) preg_match('/^[1-9]\d{0,2}(\.\d{3})+(,\d+)?$/', $text) => strtr($text, ['.' => '', ',' => '.']),
            (bool) preg_match('/^[1-9]\d{0,2}(,\d{3})+(\.\d+)?$/', $text) => str_replace(',', '', $text),
            (bool) preg_match('/^\d+([.,]\d+)?$/', $text) => str_replace(',', '.', $text),
            default => null,
        };

        if ($number === null || (float) $number > self::MAX) {
            return null;
        }

        // "1.5" biasanya 1.500 yang dianggap desimal oleh Excel, bukan harga satu setengah rupiah.
        if ((float) $number < 1000 && fmod((float) $number, 1.0) !== 0.0) {
            return null;
        }

        return (int) round((float) $number);
    }
}
