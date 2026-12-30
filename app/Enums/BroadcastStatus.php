<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum BroadcastStatus: string implements HasColor, HasLabel
{
    case Scheduled = 'scheduled';
    case Sending = 'sending';
    case Paused = 'paused';
    case Done = 'done';
    case Cancelled = 'cancelled';

    /** Yang diproses oleh scheduler. */
    public const RUNNING = [self::Scheduled, self::Sending];

    /** Yang masih bisa mengirim, sekarang atau setelah dilanjutkan. */
    public const OPEN = [...self::RUNNING, self::Paused];

    public function getLabel(): string
    {
        return match ($this) {
            self::Scheduled => 'Dijadwalkan',
            self::Sending => 'Sedang dikirim',
            self::Paused => 'Dijeda',
            self::Done => 'Selesai',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Scheduled, self::Sending => 'info',
            self::Paused => 'warning',
            self::Done => 'success',
            self::Cancelled => 'gray',
        };
    }
}
