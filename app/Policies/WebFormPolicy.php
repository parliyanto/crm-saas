<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WebForm;

/** Formulir website diatur manajer dan admin. */
class WebFormPolicy
{
    public function viewAny(User $user): bool
    {
        return (bool) $user->currentRole()?->managesAllRecords();
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, WebForm $form): bool
    {
        return (bool) $user->roleIn($form->workspace_id)?->managesAllRecords();
    }

    public function delete(User $user, WebForm $form): bool
    {
        return $this->update($user, $form);
    }

    public function deleteAny(): bool
    {
        return false;
    }
}
