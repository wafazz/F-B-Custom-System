<?php

namespace App\Policies;

use App\Models\StockMovement;
use App\Models\User;

/** Read-only in the admin: stock only changes through Stock In / Stock Out. */
class StockMovementPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canManageStock();
    }

    public function view(User $user, StockMovement $record): bool
    {
        return $user->canManageStock();
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, StockMovement $record): bool
    {
        return false;
    }

    public function delete(User $user, StockMovement $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
