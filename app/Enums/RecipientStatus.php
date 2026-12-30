<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Nasib satu penerima broadcast. */
enum RecipientStatus: string implements HasColor, HasLabel
{
    case Pending = 'pending';
    /** Sedang diserahkan ke WhatsApp. Kalau prosesnya mati di sini, tidak pernah dikirim ulang. */
    case Sending = 'sending';
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Read = 'read';
    case Failed = 'failed';
    case Skipped = 'skipped';

    /** Diterima WhatsApp dan tidak ditolak setelahnya. */
    public const SENT = [self::Sent, self::Delivered, self::Read];

    public const DELIVERED = [self::Delivered, self::Read];

    public const WAITING = [self::Pending, self::Sending];

    public static function of(MessageStatus $status): self
    {
        return self::from($status->value);
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu',
            self::Sending => 'Sedang dikirim',
            self::Sent => 'Terkirim',
            self::Delivered => 'Sampai',
            self::Read => 'Dibaca',
            self::Failed => 'Gagal',
            self::Skipped => 'Dilewati',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Read => 'success',
            self::Sent, self::Delivered => 'info',
            self::Failed => 'danger',
            default => 'gray',
        };
    }
}
