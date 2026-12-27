<?php

namespace App\Support\Billing;

use RuntimeException;

/** Pembayaran online yang tidak bisa dilanjutkan. Pesannya siap dibaca pelanggan. */
class BillingError extends RuntimeException
{
    public static function unavailable(): self
    {
        return new self('Pembayaran online sedang gangguan. Coba lagi beberapa menit lagi.');
    }
}
