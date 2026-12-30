<?php

namespace App\Support;

use App\Enums\QuoteStatus;
use App\Models\Invoice;
use App\Models\Quote;

class QuoteDocument extends CustomerDocument
{
    /** @param Quote $record */
    protected static function content(Invoice|Quote $record): array
    {
        return [
            'title' => 'Penawaran',
            'heading' => 'Penawaran Harga',
            'stamp' => $record->status === QuoteStatus::Draft ? 'DRAF: belum dikirim ke pelanggan' : null,
            'isGoodNews' => false,
            'details' => [
                'Tanggal' => $record->issued_at->translatedFormat('j F Y'),
                'Berlaku sampai' => $record->valid_until->translatedFormat('j F Y'),
                'Dibuat oleh' => $record->owner?->name,
            ],
            'afterTotal' => [],
            'blocks' => ['Catatan' => $record->notes, 'Syarat dan ketentuan' => $record->terms],
        ];
    }

    public static function filename(Invoice|Quote $record): string
    {
        return 'Penawaran-'.str_replace('/', '-', $record->number).'.pdf';
    }
}
