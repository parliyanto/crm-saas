<?php

namespace App\Http\Controllers;

use App\Models\Quote;
use App\Support\CurrentWorkspace;
use App\Support\QuoteDocument;
use Closure;
use Illuminate\Http\Response;

/** Halaman penawaran untuk pelanggan. Token acak di tautan adalah kuncinya. */
class PublicQuoteController extends Controller
{
    private const HEADERS = [
        'Cache-Control' => 'private, no-store',
        'Referrer-Policy' => 'no-referrer',
        'X-Robots-Tag' => 'noindex, nofollow',
    ];

    public function show(string $token): Response
    {
        return $this->respond($token, fn (Quote $quote) => response()->view('quotes.public', [
            'quote' => $quote,
            'document' => QuoteDocument::html($quote),
        ]));
    }

    public function pdf(string $token): Response
    {
        return $this->respond($token, fn (Quote $quote) => response(QuoteDocument::pdf($quote), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.QuoteDocument::filename($quote).'"',
        ]));
    }

    /** @param Closure(Quote): Response $callback */
    private function respond(string $token, Closure $callback): Response
    {
        $quote = Quote::findPublic($token);

        $response = $quote
            ? app(CurrentWorkspace::class)->run($quote->workspace, fn () => $callback($quote))
            : response()->view('quotes.public', ['quote' => null], 404);

        return $response->withHeaders(self::HEADERS);
    }
}
