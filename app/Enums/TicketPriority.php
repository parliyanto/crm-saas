<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum TicketPriority: string implements HasColor, HasLabel
{
    case Urgent = 'urgent';
    case High = 'high';
    case Normal = 'normal';
    case Low = 'low';

    public function getLabel(): string
    {
        return match ($this) {
            self::Urgent => 'Mendesak',
            self::High => 'Tinggi',
            self::Normal => 'Normal',
            self::Low => 'Rendah',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Urgent => 'danger',
            self::High => 'warning',
            self::Normal, self::Low => 'gray',
        };
    }

    /** Batas waktu bawaan dalam jam. Tiap perusahaan bisa menggantinya. */
    public function defaultHours(): int
    {
        return match ($this) {
            self::Urgent => 4,
            self::High => 8,
            self::Normal => 24,
            self::Low => 72,
        };
    }
}
