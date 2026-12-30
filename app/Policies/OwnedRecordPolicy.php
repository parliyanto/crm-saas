<?php

namespace App\Policies;

use App\Models\Contact;
use App\Models\Deal;
use App\Models\Invoice;
use App\Models\Quote;
use App\Models\Ticket;
use App\Models\User;

/** Sales: hanya data miliknya. Manajer dan admin: semua data, termasuk menghapus. */
abstract class OwnedRecordPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->currentRole() !== null;
    }

    public function view(User $user, Contact|Deal|Invoice|Quote|Ticket $record): bool
    {
        $role = $user->roleIn($record->workspace_id);

        return $role !== null
            && ($role->managesAllRecords() || $record->owner_id === $user->getKey());
    }

    public function create(User $user): bool
    {
        return $user->currentRole() !== null;
    }

    public function update(User $user, Contact|Deal|Invoice|Quote|Ticket $record): bool
    {
        return $this->view($user, $record);
    }

    public function delete(User $user, Contact|Deal|Invoice|Quote|Ticket $record): bool
    {
        return (bool) $user->roleIn($record->workspace_id)?->managesAllRecords();
    }

    public function restore(User $user, Contact|Deal|Invoice|Quote|Ticket $record): bool
    {
        return $this->delete($user, $record);
    }

    public function deleteAny(User $user): bool
    {
        return (bool) $user->currentRole()?->managesAllRecords();
    }

    public function restoreAny(User $user): bool
    {
        return $this->deleteAny($user);
    }

    public function forceDelete(): bool
    {
        return false;
    }

    public function forceDeleteAny(): bool
    {
        return false;
    }
}
