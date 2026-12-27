<?php

namespace App\Policies;

use App\Models\Activity;
use App\Models\User;

class ActivityPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->currentRole() !== null;
    }

    public function create(User $user): bool
    {
        return $user->currentRole() !== null;
    }

    /** Riwayat milik orang lain bisa terbaca di deal, tapi tidak bisa diubah sales. */
    public function update(User $user, Activity $activity): bool
    {
        $role = $user->roleIn($activity->workspace_id);

        return $role !== null
            && ($role->managesAllRecords() || $activity->owner_id === $user->getKey());
    }

    /** Sales boleh membatalkan rencananya, tapi tidak menghapus riwayat. */
    public function delete(User $user, Activity $activity): bool
    {
        return $this->update($user, $activity)
            && ($activity->completed_at === null || $user->roleIn($activity->workspace_id)->managesAllRecords());
    }

    public function deleteAny(): bool
    {
        return false;
    }
}
