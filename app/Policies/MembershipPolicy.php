<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Membership;
use App\Models\User;

/** Hanya admin yang mengatur tim. */
class MembershipPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->currentRole() === Role::Admin;
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Membership $membership): bool
    {
        return $user->roleIn($membership->workspace_id) === Role::Admin;
    }

    public function delete(User $user, Membership $membership): bool
    {
        return $this->update($user, $membership);
    }

    public function deleteAny(): bool
    {
        return false;
    }
}
