<?php

namespace App\Policies;

use App\Models\StockBatch;
use App\Models\User;

/** Quantity only changes through Stock In / Stock Out; a batch's dates can be corrected. */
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

    /** Dates only (see StockBatchResource edit action), and only in the user's own branches. */
    public function update(User $user, StockBatch $record): bool
    {
        if (! $user->canManageStock()) {
            return false;
        }

        $ids = $user->stockBranchIds();

        return $ids === null || in_array((int) $record->branch_id, $ids, true);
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
