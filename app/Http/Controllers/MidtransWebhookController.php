<?php

namespace App\Http\Controllers;

use App\Jobs\CheckPaymentOrder;
use App\Models\PaymentOrder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Dipanggil server Midtrans, tanpa login. Isinya hanya dipakai untuk tahu pesanan mana yang perlu
 * ditanyakan ke Midtrans, jadi notifikasi palsu tidak bisa memperpanjang apa pun.
 */
class MidtransWebhookController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $code = $request->json('order_id');
        $order = is_string($code) ? PaymentOrder::withoutGlobalScopes()->firstWhere('code', $code) : null;

        // Yang tidak dikenal tetap dijawab OK, termasuk notifikasi percobaan dari dashboard Midtrans.
        if ($order) {
            RateLimiter::attempt("midtrans:{$order->id}", 20, fn () => CheckPaymentOrder::dispatch($order->id));
        }

        return response('OK');
    }
}
