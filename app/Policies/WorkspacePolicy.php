<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;
use App\Models\Workspace;

class WorkspacePolicy
{
    /** Daftar semua perusahaan hanya ada di panel pemilik. */
    public function viewAny(User $user): bool
    {
        return $user->is_platform_owner;
    }

    public function suspend(User $user): bool
    {
        return $user->is_platform_owner;
    }

    /** Mencatat pembayaran dan mengubah masa aktif. */
    public function manageSubscription(User $user): bool
    {
        return $user->is_platform_owner;
    }

    public function create(): bool
    {
        return true;
    }

    public function view(User $user, Workspace $workspace): bool
    {
        return $user->roleIn($workspace) !== null;
    }

    public function update(User $user, Workspace $workspace): bool
    {
        return $user->roleIn($workspace) === Role::Admin;
    }
}
