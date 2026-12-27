<?php

namespace App\Enums;

enum ReportFieldType
{
    /** Pilihan tetap, atau id data lain yang namanya dicari belakangan. */
    case Option;
    case Text;
    case Money;
    case Number;
    /** Tanggal tanpa jam, sudah menurut kalender pengguna. */
    case Date;
    /** Waktu dalam UTC. */
    case DateTime;

    public function isNumeric(): bool
    {
        return in_array($this, [self::Money, self::Number], true);
    }

    public function isDate(): bool
    {
        return in_array($this, [self::Date, self::DateTime], true);
    }
}
