<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum SubscriptionStatus: string implements HasColor, HasLabel
{
    case Trial = 'trial';
    case Active = 'active';
    case Grace = 'grace';
    case Expired = 'expired';
    case Unlimited = 'unlimited';
    case Suspended = 'suspended';
    case Closing = 'closing';
    case Erased = 'erased';

    public function getLabel(): string
    {
        return match ($this) {
            self::Trial => 'Masa coba',
            self::Active => 'Berlangganan',
            self::Grace => 'Lewat jatuh tempo',
            self::Expired => 'Berakhir',
            self::Unlimited => 'Tanpa batas',
            self::Suspended => 'Dinonaktifkan',
            self::Closing => 'Menunggu dihapus',
            self::Erased => 'Sudah dihapus',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Trial => 'info',
            self::Active => 'success',
            self::Grace => 'warning',
            self::Expired, self::Suspended, self::Closing => 'danger',
            self::Unlimited, self::Erased => 'gray',
        };
    }

    public function isBlocked(): bool
    {
        return in_array($this, [self::Expired, self::Suspended, self::Closing, self::Erased], true);
    }
}
