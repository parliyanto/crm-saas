<?php

namespace App\Support;

use App\Models\Invoice;
use App\Models\Quote;
use Barryvdh\DomPDF\Facade\Pdf;

/** Dokumen untuk pelanggan: isi yang sama untuk pratinjau, halaman pelanggan, dan PDF. */
abstract class CustomerDocument
{
    /**
     * Isi yang berbeda antara penawaran dan tagihan.
     *
     * @return array{title: string, heading: string, stamp: ?string, isGoodNews: bool, details: array<string, ?string>, afterTotal: array<string, int>, blocks: array<string, ?string>}
     */
    abstract protected static function content(Invoice|Quote $record): array;

    abstract public static function filename(Invoice|Quote $record): string;

    public static function html(Invoice|Quote $record, bool $forPdf = false): string
    {
        $record->loadMissing(['workspace', 'contact', 'company', 'owner', 'items']);
        $content = static::content($record);

        return view('documents.document', [
            ...$content,
            'details' => array_filter($content['details']),
            'record' => $record,
            'workspace' => $record->workspace,
            'forPdf' => $forPdf,
        ])->render();
    }

    public static function pdf(Invoice|Quote $record): string
    {
        return Pdf::loadHTML(static::html($record, forPdf: true))
            ->setPaper('a4')
            ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isFontSubsettingEnabled' => true])
            ->output();
    }
}
