<?php

namespace App\Policies;

use App\Models\QuickReply;
use App\Models\User;

/** Diatur manajer dan admin. Sales memakainya dari halaman chat. */
class QuickReplyPolicy
{
    public function viewAny(User $user): bool
    {
        return (bool) $user->currentRole()?->managesAllRecords();
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, QuickReply $reply): bool
    {
        return (bool) $user->roleIn($reply->workspace_id)?->managesAllRecords();
    }

    public function delete(User $user, QuickReply $reply): bool
    {
        return $this->update($user, $reply);
    }

    public function deleteAny(): bool
    {
        return false;
    }
}
