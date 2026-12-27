<?php

use App\Http\Controllers\MidtransWebhookController;
use App\Http\Controllers\PublicWebFormController;
use App\Http\Controllers\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

// Dipanggil server lain: tanpa sesi, cookie, dan token CSRF. Keasliannya diperiksa di controller.
Route::post('/webhook/midtrans', MidtransWebhookController::class)->name('midtrans.webhook');

Route::get('/webhook/whatsapp/{token}', [WhatsAppWebhookController::class, 'verify'])->name('whatsapp.webhook');
Route::post('/webhook/whatsapp/{token}', [WhatsAppWebhookController::class, 'receive']);

// Formulir di website pelanggan. Juga tanpa sesi, karena di dalam iframe browser tidak mengirim cookie.
Route::prefix('/formulir/{token}')->name('web-forms.')->group(function (): void {
    Route::get('/', [PublicWebFormController::class, 'show'])->middleware('throttle:60,1,formulir')->name('show');
    Route::post('/', [PublicWebFormController::class, 'submit'])->middleware('throttle:10,1,formulir-kirim')->name('submit');
    Route::get('/terkirim', [PublicWebFormController::class, 'thanks'])->middleware('throttle:60,1,formulir')->name('thanks');
});
