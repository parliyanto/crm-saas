<?php

namespace App\Support\Billing;

use App\Models\PaymentOrder;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/** Midtrans tiruan untuk mencoba di laptop tanpa akun. Halaman bayarnya ada di BillingController. */
class DemoMidtrans extends Midtrans
{
    public const DEMO = 'demo';

    public function __construct()
    {
        parent::__construct('', false);
    }

    public static function isAvailable(): bool
    {
        return app()->isLocal();
    }

    public function mode(): string
    {
        return self::DEMO;
    }

    public function create(PaymentOrder $order, User $payer, string $returnUrl): string
    {
        return $returnUrl.'/contoh';
    }

    public static function pay(PaymentOrder $order): void
    {
        Cache::put("demo-midtrans:{$order->code}", true, now()->addWeek());
    }

    public function status(PaymentOrder $order): ?array
    {
        return Cache::has("demo-midtrans:{$order->code}")
            ? ['transaction_status' => 'settlement', 'gross_amount' => "{$order->amount}.00", 'payment_type' => 'qris']
            : null;
    }

    public function expire(PaymentOrder $order): void {}

    public function acceptsKey(): bool
    {
        return false;
    }
}
