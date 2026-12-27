<?php

namespace App\Support;

class Phone
{
    /** 0812-3456-7890, 62812..., +62 812... semuanya menjadi +62812... */
    public static function normalize(?string $phone): ?string
    {
        if (blank($phone)) {
            return null;
        }

        $international = str_starts_with(trim($phone), '+');
        $digits = preg_replace('/\D/', '', $phone);

        if ($digits === '') {
            return null;
        }

        return match (true) {
            $international => '+'.$digits,
            str_starts_with($digits, '0') => '+62'.substr($digits, 1),
            str_starts_with($digits, '62') => '+'.$digits,
            str_starts_with($digits, '8') => '+62'.$digits,
            default => $digits,
        };
    }

    public static function whatsappUrl(?string $phone): ?string
    {
        $normalized = self::normalize($phone);

        return $normalized && str_starts_with($normalized, '+')
            ? 'https://wa.me/'.substr($normalized, 1)
            : null;
    }
}
