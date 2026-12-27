<?php

namespace App\Support;

use App\Models\Quote;
use Barryvdh\DomPDF\Facade\Pdf;

/** Dokumen penawaran: isi yang sama untuk pratinjau, halaman pelanggan, dan PDF. */
class QuoteDocument
{
    public static function html(Quote $quote, bool $forPdf = false): string
    {
        $quote->loadMissing(['workspace', 'contact', 'company', 'owner', 'items']);

        return view('quotes.document', [
            'quote' => $quote,
            'workspace' => $quote->workspace,
            'forPdf' => $forPdf,
        ])->render();
    }

    public static function pdf(Quote $quote): string
    {
        return Pdf::loadHTML(self::html($quote, forPdf: true))
            ->setPaper('a4')
            ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isFontSubsettingEnabled' => true])
            ->output();
    }

    public static function filename(Quote $quote): string
    {
        return 'Penawaran-'.str_replace('/', '-', $quote->number).'.pdf';
    }
}
