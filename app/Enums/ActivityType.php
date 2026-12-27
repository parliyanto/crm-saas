<?php

namespace App\Enums;

use BackedEnum;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum ActivityType: string implements HasIcon, HasLabel
{
    case WhatsApp = 'whatsapp';
    case Call = 'call';
    case Meeting = 'meeting';
    case Email = 'email';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::WhatsApp => 'WhatsApp',
            self::Call => 'Telepon',
            self::Meeting => 'Meeting',
            self::Email => 'Email',
            self::Other => 'Lainnya',
        };
    }

    public function getIcon(): BackedEnum
    {
        return match ($this) {
            self::WhatsApp => Heroicon::OutlinedChatBubbleLeftRight,
            self::Call => Heroicon::OutlinedPhone,
            self::Meeting => Heroicon::OutlinedUserGroup,
            self::Email => Heroicon::OutlinedEnvelope,
            self::Other => Heroicon::OutlinedClipboardDocumentList,
        };
    }
}
