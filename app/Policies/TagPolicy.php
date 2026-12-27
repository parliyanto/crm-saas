<?php

namespace App\Policies;

use App\Models\Tag;
use App\Models\User;

class TagPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->currentRole() !== null;
    }

    public function create(User $user): bool
    {
        return $user->currentRole() !== null;
    }

    public function update(User $user, Tag $tag): bool
    {
        return (bool) $user->roleIn($tag->workspace_id)?->managesAllRecords();
    }

    public function delete(User $user, Tag $tag): bool
    {
        return $this->update($user, $tag);
    }

    public function deleteAny(User $user): bool
    {
        return (bool) $user->currentRole()?->managesAllRecords();
    }
}
