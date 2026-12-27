<?php

namespace App\Filament\Owner\Resources\Payments\Pages;

use App\Filament\Owner\Resources\Payments\PaymentResource;
use Filament\Resources\Pages\ListRecords;

class ListPayments extends ListRecords
{
    protected static string $resource = PaymentResource::class;

    public function getSubheading(): string
    {
        return 'Pembayaran online tercatat sendiri. Transfer dicatat dari daftar Perusahaan.';
    }
}
