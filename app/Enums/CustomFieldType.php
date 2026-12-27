<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum CustomFieldType: string implements HasLabel
{
    case Text = 'text';
    case Number = 'number';
    case Money = 'money';
    case Date = 'date';
    case Select = 'select';
    case YesNo = 'yesno';

    public function getLabel(): string
    {
        return match ($this) {
            self::Text => 'Teks',
            self::Number => 'Angka',
            self::Money => 'Rupiah',
            self::Date => 'Tanggal',
            self::Select => 'Pilihan',
            self::YesNo => 'Ya / Tidak',
        };
    }

    public function hasOptions(): bool
    {
        return in_array($this, [self::Select, self::YesNo], true);
    }

    public function isNumeric(): bool
    {
        return in_array($this, [self::Number, self::Money], true);
    }
}
