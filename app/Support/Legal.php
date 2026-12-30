<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/** Ketentuan layanan dan kebijakan privasi. Isinya di resources/views/site. */
class Legal
{
    /** Tanggal berlaku, dicatat di akun yang menyetujuinya. Ganti setiap kali isinya berubah. */
    public const VERSION = '2026-12-30';

    /** Jeda sebelum perusahaan yang diminta dihapus benar-benar hilang. */
    public const DELETION_DAYS = 14;

    public static function effectiveDate(): string
    {
        return CarbonImmutable::parse(self::VERSION)->translatedFormat('j F Y');
    }

    public static function seller(): string
    {
        return config('crm.business.name') ?: 'penyedia '.config('app.name');
    }

    public static function contact(): string
    {
        return collect([self::seller(), config('crm.business.address'), config('crm.business.email'), config('crm.support_contact')])
            ->filter()
            ->implode(', ').'.';
    }
}
