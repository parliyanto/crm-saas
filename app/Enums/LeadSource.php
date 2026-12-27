<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum LeadSource: string implements HasLabel
{
    case WhatsApp = 'whatsapp';
    case Website = 'website';
    case Instagram = 'instagram';
    case Referral = 'referral';
    case Event = 'event';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::WhatsApp => 'WhatsApp',
            self::Website => 'Website',
            self::Instagram => 'Instagram',
            self::Referral => 'Rekomendasi',
            self::Event => 'Acara / pameran',
            self::Other => 'Lainnya',
        };
    }
}
