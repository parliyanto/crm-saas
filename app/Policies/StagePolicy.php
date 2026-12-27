<?php

namespace App\Policies;

use App\Models\Stage;
use App\Models\User;

/** Tahap pipeline diatur manajer dan admin. */
class StagePolicy
{
    public function viewAny(User $user): bool
    {
        return (bool) $user->currentRole()?->managesAllRecords();
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function reorder(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Stage $stage): bool
    {
        return (bool) $user->roleIn($stage->workspace_id)?->managesAllRecords();
    }

    public function delete(User $user, Stage $stage): bool
    {
        return $this->update($user, $stage);
    }

    public function deleteAny(): bool
    {
        return false;
    }
}
