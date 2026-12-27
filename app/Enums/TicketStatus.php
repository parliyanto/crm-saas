<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum TicketStatus: string implements HasColor, HasLabel
{
    case Open = 'open';
    case Progress = 'progress';
    case Waiting = 'waiting';
    case Done = 'done';

    /** Yang harus dikerjakan tim, jadi batas waktunya berjalan. */
    public const ACTIVE = [self::Open, self::Progress];

    public function getLabel(): string
    {
        return match ($this) {
            self::Open => 'Baru',
            self::Progress => 'Dikerjakan',
            self::Waiting => 'Menunggu pelanggan',
            self::Done => 'Selesai',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Open => 'info',
            self::Progress => 'primary',
            self::Waiting => 'gray',
            self::Done => 'success',
        };
    }

    public function isActive(): bool
    {
        return in_array($this, self::ACTIVE, true);
    }
}
