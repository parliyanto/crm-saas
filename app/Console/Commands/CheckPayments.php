<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Models\PaymentOrder;
use App\Support\Billing\BillingError;
use App\Support\Billing\Checkout;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/** Menanyakan pembayaran yang belum selesai, kalau-kalau notifikasi Midtrans tidak sampai. */
class CheckPayments extends Command
{
    /** Kunci yang salah atau Midtrans yang mati membuat semuanya gagal, jadi tidak perlu dicoba satu per satu. */
    private const MAX_FAILURES = 3;

    /** Yang dibatalkan atau kedaluwarsa masih mungkin terbayar, misalnya halamannya terlanjur terbuka. */
    private const WATCH_DAYS = 3;

    protected $signature = 'crm:check-payments';

    protected $description = 'Periksa pembayaran online yang belum selesai';

    public function handle(): int
    {
        $checkout = Checkout::make();

        if (! $checkout) {
            return self::SUCCESS;
        }

        $orders = PaymentOrder::withoutGlobalScopes()
            ->where('mode', $checkout->mode())
            ->where('status', '!=', OrderStatus::Paid)
            ->where('created_at', '>=', now()->subDays(30))
            ->where(fn (Builder $query) => $query
                ->where('status', OrderStatus::Pending)
                ->orWhere(fn (Builder $query) => $query
                    ->where('created_at', '>=', now()->subDays(self::WATCH_DAYS))
                    ->where(fn (Builder $query) => $query->whereNull('checked_at')->orWhere('checked_at', '<', now()->subHour()))));

        $failures = 0;

        foreach ($orders->lazyById() as $order) {
            try {
                $checkout->check($order);
            } catch (Throwable $exception) {
                // BillingError sudah dicatat di log oleh Midtrans.
                if (! $exception instanceof BillingError) {
                    report($exception);
                }

                if (++$failures === self::MAX_FAILURES) {
                    break;
                }
            }
        }

        return $failures ? self::FAILURE : self::SUCCESS;
    }
}
