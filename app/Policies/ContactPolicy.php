<?php

namespace App\Policies;

use App\Models\User;

class ContactPolicy extends OwnedRecordPolicy
{
    /** Kontak yang digabungkan ikut terhapus, jadi haknya sama dengan menghapus. */
    public function merge(User $user): bool
    {
        return $this->deleteAny($user);
    }
}
