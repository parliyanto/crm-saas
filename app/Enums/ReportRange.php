<?php

namespace App\Enums;

use App\Support\LocalTime;
use Filament\Support\Contracts\HasLabel;

/** Rentang waktu laporan buatan sendiri, dalam tanggal kalender pengguna. */
enum ReportRange: string implements HasLabel
{
    case SevenDays = '7-hari';
    case ThisMonth = 'bulan-ini';
    case LastMonth = 'bulan-lalu';
    case ThreeMonths = '3-bulan';
    case TwelveMonths = '12-bulan';
    case ThisYear = 'tahun-ini';
    case LastYear = 'tahun-lalu';
    case All = 'semua';
    case Custom = 'pilih';

    public function getLabel(): string
    {
        return match ($this) {
            self::SevenDays => '7 hari terakhir',
            self::ThisMonth => 'Bulan ini',
            self::LastMonth => 'Bulan lalu',
            self::ThreeMonths => '3 bulan terakhir',
            self::TwelveMonths => '12 bulan terakhir',
            self::ThisYear => 'Tahun ini',
            self::LastYear => 'Tahun lalu',
            self::All => 'Semua waktu',
            self::Custom => 'Pilih tanggal',
        };
    }

    /** @return array{string, string}|null awal (termasuk) dan akhir (tidak termasuk); null berarti tanpa batas */
    public function dates(?string $from = null, ?string $until = null): ?array
    {
        $today = LocalTime::today();
        $month = $today->startOfMonth();
        $year = $today->startOfYear();

        $range = match ($this) {
            self::SevenDays => [$today->subDays(6), $today->addDay()],
            self::ThisMonth => [$month, $month->addMonth()],
            self::LastMonth => [$month->subMonth(), $month],
            self::ThreeMonths => [$month->subMonths(2), $month->addMonth()],
            self::TwelveMonths => [$month->subMonths(11), $month->addMonth()],
            self::ThisYear => [$year, $year->addYear()],
            self::LastYear => [$year->subYear(), $year],
            self::Custom => $from && $until ? [$today->parse($from), $today->parse($until)->addDay()] : null,
            self::All => null,
        };

        return $range ? array_map(fn ($date): string => $date->toDateString(), $range) : null;
    }
}
