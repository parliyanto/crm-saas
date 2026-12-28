<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\ApiKey;
use App\Models\User;

/** Hanya admin, karena sebuah kunci membuka data semua orang di perusahaan. */
class ApiKeyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->currentRole() === Role::Admin;
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, ApiKey $key): bool
    {
        return $user->roleIn($key->workspace_id) === Role::Admin;
    }

    public function delete(User $user, ApiKey $key): bool
    {
        return $this->update($user, $key);
    }

    public function deleteAny(): bool
    {
        return false;
    }
}
