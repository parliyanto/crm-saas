<?php

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;

/** Untuk panel pemilik. Admin perusahaan melihat riwayatnya sendiri di halaman Langganan. */
class PaymentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_platform_owner;
    }

    public function cancel(User $user, Payment $payment): bool
    {
        return $user->is_platform_owner && $payment->canBeCancelled();
    }
}
