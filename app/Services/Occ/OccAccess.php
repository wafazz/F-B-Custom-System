<?php

namespace App\Services\Occ;

use App\Models\Occ\ChecklistRun;
use App\Models\Occ\OccTask;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Who may see and work on a branch's checklists and tasks in the staff app. */
class OccAccess
{
    public const FLOOR_ROLES = ['branch_manager', 'cashier', 'barista'];

    public function worksAt(User $user, int $branchId): bool
    {
        return in_array($branchId, $user->activeBranchIds(), true);
    }

    public function canViewRun(User $user, ChecklistRun $run): bool
    {
        return $this->worksAt($user, (int) $run->branch_id) && $user->hasAnyRole(self::FLOOR_ROLES);
    }

    public function canWorkTask(User $user, OccTask $task): bool
    {
        return $this->worksAt($user, (int) $task->branch_id)
            && ((int) $task->user_id === (int) $user->id || ($task->role !== null && $user->hasRole($task->role)));
    }

    public function canViewTask(User $user, OccTask $task): bool
    {
        return $this->canWorkTask($user, $task)
            || ($this->worksAt($user, (int) $task->branch_id) && $user->hasRole('branch_manager'));
    }

    /** @return Builder<OccTask> Tasks this user sees: own, their role's, or the whole branch for a manager. */
    public function visibleTasks(User $user): Builder
    {
        $query = OccTask::query()->whereIn('branch_id', $user->activeBranchIds());

        if ($user->hasRole('branch_manager')) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q->where('user_id', $user->id)->orWhereIn('role', $user->getRoleNames()));
    }
}
