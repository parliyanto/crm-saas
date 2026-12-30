<?php

namespace App\Http\Controllers;

use App\Enums\QuoteStatus;
use App\Models\Invoice;
use App\Models\Quote;
use App\Support\QuoteDocument;

class PublicQuoteController extends PublicDocumentController
{
    protected const MODEL = Quote::class;

    protected const DOCUMENT = QuoteDocument::class;

    protected const NAME = 'Penawaran';

    /** @param Quote $record */
    protected function notice(Invoice|Quote $record): string
    {
        return match (true) {
            $record->isExpired() => "Masa berlaku penawaran ini sudah habis. Hubungi {$record->workspace->name} untuk harga terbaru.",
            $record->status === QuoteStatus::Accepted => 'Penawaran ini sudah disetujui.',
            $record->status === QuoteStatus::Rejected => 'Penawaran ini sudah ditutup.',
            default => 'Berlaku sampai '.$record->valid_until->translatedFormat('j F Y'),
        };
    }
}
