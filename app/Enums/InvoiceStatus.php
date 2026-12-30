<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Partial dan Paid hanya mengikuti pembayaran yang dicatat, lihat Invoice::syncPayments(). */
enum InvoiceStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Sent = 'sent';
    case Partial = 'partial';
    case Paid = 'paid';
    case Cancelled = 'cancelled';

    /** Yang masih ditunggu uangnya. */
    public const OPEN = [self::Sent, self::Partial];

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::Sent => 'Belum dibayar',
            self::Partial => 'Dibayar sebagian',
            self::Paid => 'Lunas',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft, self::Cancelled => 'gray',
            self::Sent, self::Partial => 'info',
            self::Paid => 'success',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, self::OPEN, true);
    }
}
