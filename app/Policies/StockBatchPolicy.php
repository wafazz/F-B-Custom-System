<?php

namespace App\Policies;

use App\Models\StockBatch;
use App\Models\User;

/** Staff change stock through Stock In / Stock Out; only admins may edit a batch directly. */
class StockBatchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canManageStock();
    }

    public function view(User $user, StockBatch $record): bool
    {
        return $user->canManageStock();
    }

    public function create(User $user): bool
    {
        return false;
    }

    /** Admins only. Branch staff fix stock through Stock In / Stock Out. */
    public function update(User $user, StockBatch $record): bool
    {
        return $user->hasAnyRole(['super_admin', 'hq_admin']);
    }

    public function delete(User $user, StockBatch $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
