<?php

use App\Http\Controllers\MidtransWebhookController;
use App\Http\Controllers\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

// Dipanggil server lain: tanpa sesi, cookie, dan token CSRF. Keasliannya diperiksa di controller.
Route::post('/webhook/midtrans', MidtransWebhookController::class)->name('midtrans.webhook');

Route::get('/webhook/whatsapp/{token}', [WhatsAppWebhookController::class, 'verify'])->name('whatsapp.webhook');
Route::post('/webhook/whatsapp/{token}', [WhatsAppWebhookController::class, 'receive']);
