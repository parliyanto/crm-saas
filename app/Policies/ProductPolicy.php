<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;

/** Semua anggota melihat katalog. Nama dan harga hanya diatur manajer dan admin. */
class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->currentRole() !== null;
    }

    public function view(User $user, Product $product): bool
    {
        return $user->roleIn($product->workspace_id) !== null;
    }

    public function create(User $user): bool
    {
        return (bool) $user->currentRole()?->managesAllRecords();
    }

    public function update(User $user, Product $product): bool
    {
        return (bool) $user->roleIn($product->workspace_id)?->managesAllRecords();
    }

    public function delete(User $user, Product $product): bool
    {
        return $this->update($user, $product);
    }

    public function deleteAny(): bool
    {
        return false;
    }
}
