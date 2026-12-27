<?php

namespace App\Enums;

use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Filament\Support\Contracts\HasLabel;

enum ReportPeriod: string implements HasLabel
{
    case ThisMonth = 'bulan-ini';
    case LastMonth = 'bulan-lalu';
    case ThreeMonths = '3-bulan';
    case ThisYear = 'tahun-ini';

    public function getLabel(): string
    {
        return match ($this) {
            self::ThisMonth => 'Bulan ini',
            self::LastMonth => 'Bulan lalu',
            self::ThreeMonths => '3 bulan terakhir',
            self::ThisYear => 'Tahun ini',
        };
    }

    /** @return array{CarbonImmutable, CarbonImmutable} awal (termasuk) dan akhir (tidak termasuk), dalam UTC */
    public function range(): array
    {
        return match ($this) {
            self::ThisMonth => [LocalTime::monthStart(), LocalTime::monthStart(1)],
            self::LastMonth => [LocalTime::monthStart(-1), LocalTime::monthStart()],
            self::ThreeMonths => [LocalTime::monthStart(-2), LocalTime::monthStart(1)],
            self::ThisYear => [LocalTime::yearStart(), LocalTime::monthStart(1)],
        };
    }
}
