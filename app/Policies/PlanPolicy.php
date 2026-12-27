<?php

namespace App\Policies;

use App\Models\Plan;
use App\Models\User;

class PlanPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_platform_owner;
    }

    public function create(User $user): bool
    {
        return $user->is_platform_owner;
    }

    public function update(User $user, Plan $plan): bool
    {
        return $user->is_platform_owner;
    }

    public function delete(User $user, Plan $plan): bool
    {
        return $user->is_platform_owner && ! $plan->isUsed();
    }

    public function deleteAny(): bool
    {
        return false;
    }
}
