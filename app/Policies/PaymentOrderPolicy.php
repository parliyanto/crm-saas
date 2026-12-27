<?php

namespace App\Policies;

use App\Models\User;

/** Untuk panel pemilik. Admin perusahaan membuka tagihannya lewat BillingController. */
class PaymentOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_platform_owner;
    }

    public function update(User $user): bool
    {
        return $user->is_platform_owner;
    }
}
