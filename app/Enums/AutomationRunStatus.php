<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum AutomationRunStatus: string implements HasColor, HasLabel
{
    case Done = 'done';
    case Skipped = 'skipped';
    case Failed = 'failed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Done => 'Berhasil',
            self::Skipped => 'Dilewati',
            self::Failed => 'Gagal',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Done => 'success',
            self::Skipped => 'gray',
            self::Failed => 'danger',
        };
    }
}
