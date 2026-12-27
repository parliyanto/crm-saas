<?php

namespace App\Jobs;

use App\Models\PaymentOrder;
use App\Support\Billing\Checkout;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Kalau tetap gagal, crm:check-payments mencobanya lagi. */
class CheckPaymentOrder implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(private readonly int $orderId) {}

    public function handle(): void
    {
        if ($order = PaymentOrder::withoutGlobalScopes()->find($this->orderId)) {
            Checkout::make()?->check($order);
        }
    }
}
