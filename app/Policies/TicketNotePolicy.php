<?php

namespace App\Policies;

use App\Models\User;

/** Dibuka dari halaman tiket, jadi hak aksesnya mengikuti tiketnya. Catatan tidak pernah diubah atau dihapus. */
class TicketNotePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->currentRole() !== null;
    }

    public function create(User $user): bool
    {
        return $user->currentRole() !== null;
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
