<?php

namespace App\Policies;

use App\Models\Company;
use App\Models\User;

/** Daftar perusahaan dipakai bersama supaya tidak dobel; menghapus hanya manajer dan admin. */
class CompanyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->currentRole() !== null;
    }

    public function view(User $user, Company $company): bool
    {
        return $user->roleIn($company->workspace_id) !== null;
    }

    public function create(User $user): bool
    {
        return $user->currentRole() !== null;
    }

    public function update(User $user, Company $company): bool
    {
        return $this->view($user, $company);
    }

    public function delete(User $user, Company $company): bool
    {
        return (bool) $user->roleIn($company->workspace_id)?->managesAllRecords();
    }

    public function restore(User $user, Company $company): bool
    {
        return $this->delete($user, $company);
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
