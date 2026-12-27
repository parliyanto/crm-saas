<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum MessageStatus: string implements HasLabel
{
    case Received = 'received';
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Read = 'read';
    case Failed = 'failed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Received => 'Masuk',
            self::Sent => 'Terkirim',
            self::Delivered => 'Sampai',
            self::Read => 'Dibaca',
            self::Failed => 'Gagal',
        };
    }

    /** Kabar dari Meta bisa datang tidak berurutan, jadi status tidak pernah mundur. */
    public function canBecome(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Sent => [self::Delivered, self::Read, self::Failed],
            self::Delivered => [self::Read],
            default => [],
        }, true);
    }
}
