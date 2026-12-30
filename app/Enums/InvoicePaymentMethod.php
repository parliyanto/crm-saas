<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum InvoicePaymentMethod: string implements HasLabel
{
    case Transfer = 'transfer';
    case Cash = 'cash';
    case Qris = 'qris';
    case Card = 'card';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::Transfer => 'Transfer bank',
            self::Cash => 'Tunai',
            self::Qris => 'QRIS',
            self::Card => 'Kartu',
            self::Other => 'Lainnya',
        };
    }
}
