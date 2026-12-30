<?php

use App\Http\Controllers\ApiDocsController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\InviteLinkController;
use App\Http\Controllers\PublicInvoiceController;
use App\Http\Controllers\PublicQuoteController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\WorkspaceDataController;
use Filament\Http\Middleware\Authenticate;
use Illuminate\Support\Facades\Route;

Route::get('/', SiteController::class)->name('home');
Route::view('/bantuan', 'site.help')->name('help');
Route::view('/ketentuan', 'site.terms')->name('terms');
Route::view('/privasi', 'site.privacy')->name('privacy');
Route::get('/dokumentasi-api', ApiDocsController::class)->name('api.docs');

Route::middleware('throttle:30,1')->group(function (): void {
    Route::get('/undangan/{token}', [InvitationController::class, 'show'])->name('invitations.show');
    Route::post('/undangan/{token}', [InvitationController::class, 'accept'])->name('invitations.accept');

    Route::get('/gabung/{token}', [InviteLinkController::class, 'show'])->name('invite-links.show');
    Route::post('/gabung/{token}', [InviteLinkController::class, 'join'])->name('invite-links.join');

    // Dibuka pelanggan dari tautan WhatsApp, tanpa login.
    Route::get('/penawaran/{token}', [PublicQuoteController::class, 'show'])->name('quotes.public');
    Route::get('/penawaran/{token}/pdf', [PublicQuoteController::class, 'pdf'])->name('quotes.public.pdf');
    Route::get('/tagihan/{token}', [PublicInvoiceController::class, 'show'])->name('invoices.public');
    Route::get('/tagihan/{token}/pdf', [PublicInvoiceController::class, 'pdf'])->name('invoices.public.pdf');
});

// Di luar panel, karena perusahaan yang aksesnya tertutup juga harus bisa membayar.
Route::middleware(['panel:app', Authenticate::class, 'throttle:30,1'])->prefix('/bayar/{workspace}')->group(function (): void {
    Route::post('/', [BillingController::class, 'pay'])->name('billing.pay');
    Route::get('/{order}', [BillingController::class, 'show'])->name('billing.show');
    Route::post('/{order}/batal', [BillingController::class, 'cancel'])->name('billing.cancel');
    Route::get('/{order}/contoh', [BillingController::class, 'demo'])->name('billing.demo');
    Route::post('/{order}/contoh', [BillingController::class, 'payDemo']);
});

Route::post('/batal-hapus/{workspace}', [WorkspaceDataController::class, 'keep'])
    ->middleware(['panel:app', Authenticate::class, 'throttle:30,1'])
    ->name('workspaces.keep');
