<?php

namespace App\Http\Controllers;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\Quote;
use App\Support\InvoiceDocument;
use App\Support\Rupiah;

class PublicInvoiceController extends PublicDocumentController
{
    protected const MODEL = Invoice::class;

    protected const DOCUMENT = InvoiceDocument::class;

    protected const NAME = 'Tagihan';

    /** @param Invoice $record */
    protected function notice(Invoice|Quote $record): string
    {
        $due = $record->due_date->translatedFormat('j F Y');
        $amount = Rupiah::format($record->remaining());

        return match (true) {
            $record->status === InvoiceStatus::Paid => 'Tagihan ini sudah lunas. Terima kasih.',
            $record->status === InvoiceStatus::Cancelled => 'Tagihan ini sudah dibatalkan dan tidak perlu dibayar.',
            $record->isOverdue() => "Belum dibayar {$amount}. Jatuh temponya sudah lewat, {$due}.",
            default => "Belum dibayar {$amount}, jatuh tempo {$due}.",
        };
    }
}
