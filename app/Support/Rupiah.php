<?php

namespace App\Support;

class Rupiah
{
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
}
