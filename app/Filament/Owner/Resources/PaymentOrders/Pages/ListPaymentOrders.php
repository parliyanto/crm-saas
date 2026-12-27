<?php

namespace App\Filament\Owner\Resources\PaymentOrders\Pages;

use App\Filament\Owner\Resources\PaymentOrders\PaymentOrderResource;
use App\Support\Billing\Checkout;
use App\Support\Billing\DemoMidtrans;
use App\Support\Billing\Midtrans;
use Filament\Resources\Pages\ListRecords;

class ListPaymentOrders extends ListRecords
{
    protected static string $resource = PaymentOrderResource::class;

    public function getSubheading(): string
    {
        return match (Checkout::make()?->mode()) {
            Midtrans::LIVE => 'Tagihan yang dibuat pelanggan lewat Midtrans.',
            Midtrans::SANDBOX => 'Mode percobaan Midtrans (sandbox). Tidak ada uang sungguhan.',
            DemoMidtrans::DEMO => 'Mode contoh di laptop, tanpa akun Midtrans.',
            default => 'Pembayaran online belum dinyalakan. Isi MIDTRANS_SERVER_KEY di server.',
        };
    }
}
