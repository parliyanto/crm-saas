<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Invitation;
use App\Models\User;

/** Hanya admin yang mengatur tim. */
class InvitationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->currentRole() === Role::Admin;
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Invitation $invitation): bool
    {
        return $user->roleIn($invitation->workspace_id) === Role::Admin;
    }

    public function delete(User $user, Invitation $invitation): bool
    {
        return $this->update($user, $invitation);
    }

    public function deleteAny(): bool
    {
        return false;
    }
}
