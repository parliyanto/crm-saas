<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\ActivityController;
use App\Http\Controllers\Api\ApiController;
use App\Http\Controllers\Api\CompanyController;
use App\Http\Controllers\Api\ContactController;
use App\Http\Controllers\Api\DealController;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\QuoteController;
use App\Http\Controllers\Api\ReferenceController;
use App\Http\Controllers\Api\TicketController;
use Illuminate\Contracts\View\View;

/** Dokumentasi untuk programmer pelanggan. Terbuka tanpa login, dan tidak berisi data siapa pun. */
class ApiDocsController extends Controller
{
    /** @var list<class-string<ApiController>> */
    private const RESOURCES = [ContactController::class, CompanyController::class, DealController::class, ProductController::class, TicketController::class, ActivityController::class, QuoteController::class, InvoiceController::class];

    public function __invoke(): View
    {
        return view('api.docs', [
            'base' => url('/api/v1'),
            'resources' => self::RESOURCES,
            'references' => ReferenceController::PATHS,
            'limit' => config('crm.api_per_minute'),
        ]);
    }
}
