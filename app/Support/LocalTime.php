<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/** Batas hari menurut zona waktu pengguna, dikembalikan dalam UTC seperti isi database. */
class LocalTime
{
    public static function endOfToday(): CarbonImmutable
    {
        return self::now()->endOfDay()->utc();
    }

    /** Tanggal hari ini, sebentuk dengan kolom bertipe date (tengah malam UTC). */
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(self::now()->toDateString(), 'UTC');
    }

    /** Jam $hour, $days hari dari sekarang. */
    public static function inDays(int $days, int $hour = 9): CarbonImmutable
    {
        return self::now()->addDays($days)->setTime($hour, 0)->utc();
    }

    /** Awal tanggal $date (contoh: 2026-01-31), ditambah $days hari. */
    public static function dayStart(string $date, int $days = 0): CarbonImmutable
    {
        return CarbonImmutable::parse($date, config('crm.timezone'))->startOfDay()->addDays($days)->utc();
    }

    /** Awal bulan, $offset bulan dari bulan ini. */
    public static function monthStart(int $offset = 0): CarbonImmutable
    {
        return self::now()->startOfMonth()->addMonths($offset)->utc();
    }

    public static function yearStart(): CarbonImmutable
    {
        return self::now()->startOfYear()->utc();
    }

    private static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(config('crm.timezone'));
    }
}
