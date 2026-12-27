<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum AutomationRecipient: string implements HasLabel
{
    case Owner = 'owner';
    case Managers = 'managers';
    case Member = 'member';

    public function getLabel(): string
    {
        return match ($this) {
            self::Owner => 'Penanggung jawabnya',
            self::Managers => 'Semua manajer dan admin',
            self::Member => 'Orang tertentu',
        };
    }
}
