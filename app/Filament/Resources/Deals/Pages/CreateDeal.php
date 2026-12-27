<?php

namespace App\Filament\Resources\Deals\Pages;

use App\Filament\Pages\Pipeline;
use App\Filament\Resources\Deals\DealResource;
use Filament\Resources\Pages\CreateRecord;

class CreateDeal extends CreateRecord
{
    protected static string $resource = DealResource::class;

    protected function getRedirectUrl(): string
    {
        return Pipeline::getUrl();
    }
}
