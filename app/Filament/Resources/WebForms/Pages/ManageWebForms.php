<?php

namespace App\Filament\Resources\WebForms\Pages;

use App\Filament\Resources\WebForms\WebFormResource;
use App\Models\WebForm;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManageWebForms extends ManageRecords
{
    protected static string $resource = WebFormResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->modalWidth('3xl')
                ->createAnother(false)
                ->successNotificationTitle('Formulir dibuat. Tekan "Pasang" untuk mengambil tautannya.')
                ->before(function (CreateAction $action): void {
                    if (WebForm::count() >= WebForm::MAX) {
                        Notification::make()->danger()->title('Sudah mencapai batas '.WebForm::MAX.' formulir')->send();
                        $action->halt();
                    }
                }),
        ];
    }
}
