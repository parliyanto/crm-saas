<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum AutomationAction: string implements HasLabel
{
    case FollowUp = 'follow_up';
    case Notify = 'notify';
    case MoveStage = 'move_stage';
    case AddTag = 'add_tag';

    public function getLabel(): string
    {
        return match ($this) {
            self::FollowUp => 'Buat follow-up',
            self::Notify => 'Kirim pemberitahuan (lonceng)',
            self::MoveStage => 'Pindahkan deal ke tahap lain',
            self::AddTag => 'Beri tag pada kontaknya',
        };
    }
}
