<?php

namespace App\Policies;

use App\Models\RecordChange;
use App\Models\User;

/**
 * Daftar semua perubahan hanya untuk manajer dan admin, karena berisi data semua sales. Riwayat satu data
 * bisa dilihat siapa pun yang boleh membuka datanya. Tidak ada yang bisa mengubah atau menghapusnya.
 */
class RecordChangePolicy
{
    public function viewAny(User $user): bool
    {
        return (bool) $user->currentRole()?->managesAllRecords();
    }

    public function view(User $user, RecordChange $change): bool
    {
        return (bool) $user->roleIn($change->workspace_id)?->managesAllRecords();
    }

    public function create(): bool
    {
        return false;
    }

    public function update(): bool
    {
        return false;
    }

    public function delete(): bool
    {
        return false;
    }

    public function deleteAny(): bool
    {
        return false;
    }
}
