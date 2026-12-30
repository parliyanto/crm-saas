<?php

namespace App\Support;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\Quote;

class InvoiceDocument extends CustomerDocument
{
    /** @param Invoice $record */
    protected static function content(Invoice|Quote $record): array
    {
        $record->loadMissing('quote');

        return [
            'title' => 'Tagihan',
            'heading' => 'Tagihan (Invoice)',
            'stamp' => match ($record->status) {
                InvoiceStatus::Draft => 'DRAF: belum dikirim ke pelanggan',
                InvoiceStatus::Paid => 'LUNAS',
                InvoiceStatus::Cancelled => 'DIBATALKAN: tagihan ini tidak perlu dibayar',
                default => null,
            },
            'isGoodNews' => $record->status === InvoiceStatus::Paid,
            'details' => [
                'Tanggal' => $record->issued_at->translatedFormat('j F Y'),
                'Jatuh tempo' => $record->due_date->translatedFormat('j F Y'),
                'Penawaran' => $record->quote?->number,
                'Dibuat oleh' => $record->owner?->name,
            ],
            'afterTotal' => $record->paid > 0 ? ['Sudah dibayar' => $record->paid, 'Sisa tagihan' => $record->remaining()] : [],
            'blocks' => ['Cara pembayaran' => $record->terms, 'Catatan' => $record->notes],
        ];
    }

    public static function filename(Invoice|Quote $record): string
    {
        return 'Tagihan-'.str_replace('/', '-', $record->number).'.pdf';
    }
}
