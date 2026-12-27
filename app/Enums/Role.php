<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum Role: string implements HasColor, HasLabel
{
    case Admin = 'admin';
    case Manager = 'manager';
    case Sales = 'sales';

    public function getLabel(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Manager => 'Manajer',
            self::Sales => 'Sales',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Admin => 'danger',
            self::Manager => 'warning',
            self::Sales => 'info',
        };
    }

    /** Boleh melihat dan mengelola data milik semua sales. */
    public function managesAllRecords(): bool
    {
        return $this !== self::Sales;
    }
}
