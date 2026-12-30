<?php

namespace App\Filament\Resources\Deals\Pages;

use App\Filament\Pages\Pipeline;
use App\Filament\Resources\Deals\DealResource;
use Filament\Resources\Pages\CreateRecord;
use Livewire\Attributes\Url;

class CreateDeal extends CreateRecord
{
    protected static string $resource = DealResource::class;

    /** Dari tombol "Tambah deal" di papan pipeline. */
    #[Url]
    public string $pipeline = '';

    protected function getRedirectUrl(): string
    {
        return Pipeline::urlFor($this->getRecord());
    }
}
