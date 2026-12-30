<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Quote;
use App\Support\CurrentWorkspace;
use App\Support\CustomerDocument;
use Closure;
use Illuminate\Http\Response;

/** Halaman dokumen untuk pelanggan. Token acak di tautan adalah kuncinya. */
abstract class PublicDocumentController extends Controller
{
    /** @var class-string<Invoice|Quote> */
    protected const MODEL = Quote::class;

    /** @var class-string<CustomerDocument> */
    protected const DOCUMENT = CustomerDocument::class;

    protected const NAME = '';

    private const HEADERS = [
        'Cache-Control' => 'private, no-store',
        'Referrer-Policy' => 'no-referrer',
        'X-Robots-Tag' => 'noindex, nofollow',
    ];

    /** Kalimat di atas dokumen tentang keadaannya sekarang. */
    abstract protected function notice(Invoice|Quote $record): string;

    public function show(string $token): Response
    {
        return $this->respond($token, fn (Invoice|Quote $record) => response()->view('documents.public', [
            'record' => $record,
            'name' => static::NAME,
            'notice' => $this->notice($record),
            'document' => static::DOCUMENT::html($record),
        ]));
    }

    public function pdf(string $token): Response
    {
        return $this->respond($token, fn (Invoice|Quote $record) => response(static::DOCUMENT::pdf($record), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.static::DOCUMENT::filename($record).'"',
        ]));
    }

    /** @param Closure(Invoice|Quote): Response $callback */
    private function respond(string $token, Closure $callback): Response
    {
        $record = static::MODEL::findPublic($token);

        $response = $record
            ? app(CurrentWorkspace::class)->run($record->workspace, fn () => $callback($record))
            : response()->view('documents.public', ['record' => null, 'name' => static::NAME], 404);

        return $response->withHeaders(self::HEADERS);
    }
}
