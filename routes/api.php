<?php

use App\Http\Controllers\Api\ActivityController;
use App\Http\Controllers\Api\CompanyController;
use App\Http\Controllers\Api\ContactController;
use App\Http\Controllers\Api\DealController;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\QuoteController;
use App\Http\Controllers\Api\ReferenceController;
use App\Http\Controllers\Api\TicketController;
use App\Http\Middleware\AuthenticateApiKey;
use App\Http\Middleware\ReplayIdempotentRequest;
use Illuminate\Support\Facades\Route;

// Alamatnya /api/v1/... Isi tiap data diatur di controllernya, dan dokumentasinya dibuat dari sana.
Route::middleware([AuthenticateApiKey::class, 'throttle:api', ReplayIdempotentRequest::class])->group(function (): void {
    Route::get('/me', [ReferenceController::class, 'me']);
    Route::get('/stages', [ReferenceController::class, 'stages']);
    Route::get('/members', [ReferenceController::class, 'members']);
    Route::get('/tags', [ReferenceController::class, 'tags']);
    Route::get('/custom-fields', [ReferenceController::class, 'customFields']);

    foreach ([ContactController::class, CompanyController::class, DealController::class, ProductController::class, TicketController::class, ActivityController::class, QuoteController::class, InvoiceController::class] as $controller) {
        Route::prefix($controller::PATH)->group(function () use ($controller): void {
            $methods = $controller::METHODS;

            Route::get('/', [$controller, 'index']);
            Route::get('/{id}', [$controller, 'show'])->where('id', '[0-9]{1,18}');

            if (in_array('store', $methods, true)) {
                Route::post('/', [$controller, 'store']);
            }

            if (in_array('update', $methods, true)) {
                Route::patch('/{id}', [$controller, 'update'])->where('id', '[0-9]{1,18}');
            }
        });
    }
});
