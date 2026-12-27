<?php

namespace App\Policies;

use App\Models\CustomField;
use App\Models\User;

/** Kolom tambahan diatur manajer dan admin. Semua anggota mengisinya lewat form biasa. */
class CustomFieldPolicy
{
    public function viewAny(User $user): bool
    {
        return (bool) $user->currentRole()?->managesAllRecords();
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function reorder(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, CustomField $field): bool
    {
        return (bool) $user->roleIn($field->workspace_id)?->managesAllRecords();
    }

    public function delete(User $user, CustomField $field): bool
    {
        return $this->update($user, $field);
    }

    public function deleteAny(): bool
    {
        return false;
    }
}
