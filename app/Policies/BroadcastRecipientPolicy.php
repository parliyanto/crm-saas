<?php

namespace App\Policies;

use App\Models\User;

/** Daftar penerima dibuka dari halaman broadcast, dan tidak pernah diubah dengan tangan. */
class BroadcastRecipientPolicy
{
    public function viewAny(User $user): bool
    {
        return (bool) $user->currentRole()?->managesAllRecords();
    }
}
