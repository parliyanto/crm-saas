<?php

namespace App\Policies;

use App\Models\Automation;
use App\Models\User;

/** Aturan otomatis diatur manajer dan admin, tapi berlaku untuk data semua anggota. */
class AutomationPolicy
{
    public function viewAny(User $user): bool
    {
        return (bool) $user->currentRole()?->managesAllRecords();
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Automation $automation): bool
    {
        return (bool) $user->roleIn($automation->workspace_id)?->managesAllRecords();
    }

    public function delete(User $user, Automation $automation): bool
    {
        return $this->update($user, $automation);
    }

    public function deleteAny(): bool
    {
        return false;
    }
}
