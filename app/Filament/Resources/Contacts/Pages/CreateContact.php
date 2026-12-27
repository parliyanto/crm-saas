<?php

namespace App\Filament\Resources\Contacts\Pages;

use App\Filament\Resources\Contacts\ContactResource;
use Filament\Resources\Pages\CreateRecord;

class CreateContact extends CreateRecord
{
    protected static string $resource = ContactResource::class;

    /** Supaya aturan otomatis baru jalan setelah tag dari form tersimpan, dan tidak tertimpa. */
    protected ?bool $hasDatabaseTransactions = true;
}
