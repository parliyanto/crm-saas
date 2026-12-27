<?php

namespace App\Filament\Resources\Automations\Pages;

use App\Filament\Resources\Automations\AutomationResource;
use App\Models\Automation;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManageAutomations extends ManageRecords
{
    protected static string $resource = AutomationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->before(function (CreateAction $action): void {
                if (Automation::count() >= Automation::MAX) {
                    Notification::make()->danger()->title('Sudah mencapai batas '.Automation::MAX.' aturan')->send();
                    $action->halt();
                }
            }),
        ];
    }
}
