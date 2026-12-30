<?php

namespace App\Policies;

use App\Enums\BroadcastStatus;
use App\Models\Broadcast;
use App\Models\User;

/** Broadcast berbiaya dan memengaruhi nama baik nomor perusahaan, jadi hanya untuk manajer dan admin. */
class BroadcastPolicy
{
    public function viewAny(User $user): bool
    {
        return (bool) $user->currentRole()?->managesAllRecords();
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function view(User $user, Broadcast $broadcast): bool
    {
        return (bool) $user->roleIn($broadcast->workspace_id)?->managesAllRecords();
    }

    public function update(User $user, Broadcast $broadcast): bool
    {
        return $this->view($user, $broadcast);
    }

    /** Yang pernah mengirim tetap disimpan, karena dipakai untuk tahu siapa yang baru dikirimi. */
    public function delete(User $user, Broadcast $broadcast): bool
    {
        return $this->view($user, $broadcast) && $broadcast->status === BroadcastStatus::Cancelled && $broadcast->started_at === null;
    }

    public function deleteAny(): bool
    {
        return false;
    }
}
