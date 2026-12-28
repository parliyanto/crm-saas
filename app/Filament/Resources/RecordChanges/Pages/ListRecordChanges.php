<?php

namespace App\Filament\Resources\RecordChanges\Pages;

use App\Filament\Resources\RecordChanges\RecordChangeResource;
use Filament\Resources\Pages\ListRecords;

class ListRecordChanges extends ListRecords
{
    protected static string $resource = RecordChangeResource::class;

    protected static ?string $title = 'Riwayat perubahan';

    public function getSubheading(): string
    {
        return 'Siapa mengubah apa di kontak, perusahaan, deal, penawaran, produk, dan tiket. Catatan ini tidak bisa diubah atau dihapus.';
    }
}
