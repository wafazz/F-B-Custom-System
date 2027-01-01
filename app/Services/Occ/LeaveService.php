<?php

namespace App\Services\Occ;

use App\Models\Branch;
use App\Models\Occ\ChecklistRun;
use App\Models\Occ\LeaveRequest;
use App\Models\Occ\OccTask;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Leave: replacement accepts, then branch manager, then admin or owner. */
class LeaveService
{
    public function __construct(private OccNotifier $notifier, private OccGenerator $generator) {}

    /** @return Collection<int, User> Colleagues who may stand in for this user. */
    public function replacementOptions(User $user): Collection
    {
        $branches = $user->activeBranchIds();

        // Branch-level staff with no active branch must not fall through to the HQ list.
        if ($branches === [] && $user->hasAnyRole(OccAccess::FLOOR_ROLES)) {
            return new Collection;
        }

        $query = User::role(User::STAFF_ROLES)->whereKeyNot($user->id)->orderBy('name');

        // Branch staff pick from their branch; HQ staff pick from other HQ staff.
        return $branches === []
            ? $query->whereDoesntHave('branches', fn ($q) => $q->where('branch_staff.is_active', true))->get()
            : $query->whereHas('branches', fn ($q) => $q->whereIn('branches.id', $branches)->where('branch_staff.is_active', true))->get();
    }

    /** @param  array{type: string, start_date: string, end_date: string, reason: string, replacement_user_id: int, attachment_path?: ?string}  $data */
    public function apply(User $user, array $data): LeaveRequest
    {
        $leave = DB::transaction(function () use ($user, $data): LeaveRequest {
            // Serialises two submissions from the same person.
            User::query()->whereKey($user->id)->lockForUpdate()->first();

            $start = $data['start_date'];
            $end = $data['end_date'];
            $replacementId = (int) $data['replacement_user_id'];

            if (! $this->replacementOptions($user)->contains('id', $replacementId)) {
                $this->fail('replacement_user_id', 'Choose a replacement from your own branch.');
            }
            if (LeaveRequest::where('user_id', $user->id)->overlapping($start, $end)->exists()) {
                $this->fail('start_date', 'You already have a leave request on these dates.');
            }
            if (LeaveRequest::where('user_id', $replacementId)->overlapping($start, $end)->exists()) {
                $this->fail('replacement_user_id', 'This replacement is not available: they have leave on these dates.');
            }

            $mine = $user->branches()->wherePivot('is_active', true)->orderByDesc('branch_staff.is_primary')->get();
            $theirs = User::findOrFail($replacementId)->activeBranchIds();
            /** @var Branch|null $branch */
            $branch = $mine->first(fn ($b) => in_array((int) $b->id, $theirs, true));

            return LeaveRequest::create([
                ...$data,
                'user_id' => $user->id,
                'branch_id' => $branch?->id,
                'status' => 'awaiting_replacement',
            ]);
        });

        $this->notifier->users([$leave->replacement], "{$this->summary($leave)}\nYou are named as the replacement. Please accept or decline in the staff app.");

        return $leave;
    }

    /** The step this user may act on now, or null. */
    public function actionFor(LeaveRequest $leave, User $actor): ?string
    {
        if ($actor->id === $leave->user_id) {
            return null;
        }

        return match (true) {
            $leave->status === 'awaiting_replacement' && $actor->id === $leave->replacement_user_id => 'replacement',
            $leave->status === 'awaiting_manager' && $this->managers($leave)->contains('id', $actor->id) => 'manager',
            $leave->status === 'awaiting_final' && $actor->isOccAdmin() => 'final',
            default => null,
        };
    }

    /** Whoever is due to act may reject; owner and HQ admin may also close a request stuck at an earlier step. */
    public function canReject(LeaveRequest $leave, User $actor): bool
    {
        if ($this->actionFor($leave, $actor) !== null) {
            return true;
        }

        return $actor->id !== $leave->user_id && $actor->isOccAdmin() && ! in_array($leave->status, ['approved', 'rejected'], true);
    }

    public function approve(LeaveRequest $leave, User $actor): void
    {
        [$leave, $step] = DB::transaction(function () use ($leave, $actor): array {
            $leave = LeaveRequest::query()->lockForUpdate()->findOrFail($leave->id);
            $step = $this->actionFor($leave, $actor);
            abort_if($step === null, 403);

            /** @var 'replacement'|'manager'|'final' $step */
            match ($step) {
                'replacement' => $leave->update([
                    'replacement_accepted_at' => now(),
                    'status' => $this->needsManager($leave) ? 'awaiting_manager' : 'awaiting_final',
                ]),
                'manager' => $leave->update([
                    'manager_id' => $actor->id,
                    'manager_approved_at' => now(),
                    'status' => 'awaiting_final',
                ]),
                'final' => $leave->update([
                    'final_id' => $actor->id,
                    'final_approved_at' => now(),
                    'status' => 'approved',
                ]),
            };

            if ($step === 'final') {
                $this->handOver($leave);
            }

            return [$leave, $step];
        });

        if ($leave->status === 'awaiting_manager') {
            $this->notifier->users($this->managers($leave), "{$this->summary($leave)}\nWaiting for your approval.");
        } elseif ($leave->status === 'awaiting_final') {
            $this->notifier->admins("{$this->summary($leave)}\nWaiting for admin / owner approval.");
        } elseif ($step === 'final') {
            $this->notifier->users([$leave->user], "{$this->summary($leave)}\nYour leave is APPROVED.");
            $this->notifier->users([$leave->replacement], "{$this->summary($leave)}\nApproved. You are covering these dates.");
        }
    }

    public function reject(LeaveRequest $leave, User $actor, string $reason): void
    {
        if (trim($reason) === '') {
            $this->fail('reason', 'A reason is required.');
        }

        $leave = DB::transaction(function () use ($leave, $actor, $reason): LeaveRequest {
            $leave = LeaveRequest::query()->lockForUpdate()->findOrFail($leave->id);
            abort_unless($this->canReject($leave, $actor), 403);
            $leave->update([
                'status' => 'rejected',
                'rejected_by' => $actor->id,
                'rejected_at' => now(),
                'reject_reason' => trim($reason),
            ]);

            return $leave;
        });

        $this->notifier->users([$leave->user], "{$this->summary($leave)}\nYour leave was REJECTED. Reason: {$leave->reject_reason}");
    }

    /** @return Collection<int, User> Branch managers who can act on this request. */
    public function managers(LeaveRequest $leave): Collection
    {
        if ($leave->branch_id === null) {
            return new Collection;
        }

        return User::role('branch_manager')
            ->whereKeyNot($leave->user_id)
            ->whereHas('branches', fn ($q) => $q->where('branches.id', $leave->branch_id)->where('branch_staff.is_active', true))
            ->get();
    }

    /** Branch managers and HQ staff skip the manager step, as does a branch with no manager. */
    private function needsManager(LeaveRequest $leave): bool
    {
        return ! $leave->user->hasRole('branch_manager') && $this->managers($leave)->isNotEmpty();
    }

    /** Puts the replacement on records that already exist for the leave dates. */
    private function handOver(LeaveRequest $leave): void
    {
        $note = "{$leave->replacement->name} covering {$leave->user->name}";
        $range = [$leave->start_date->toDateString(), $leave->end_date->copy()->endOfDay()->toDateTimeString()];

        OccTask::query()->where('user_id', $leave->user_id)
            ->whereIn('status', ['due', 'overdue'])
            ->whereBetween('business_date', $range)
            ->update(['user_id' => $leave->replacement_user_id, 'cover_note' => $note]);

        if ($leave->branch_id !== null) {
            ChecklistRun::query()->where('branch_id', $leave->branch_id)
                ->whereNull('submitted_at')
                ->whereBetween('business_date', $range)
                ->get()
                ->each(fn (ChecklistRun $run) => $run->update([
                    'cover_note' => $this->generator->branchCoverNote((int) $leave->branch_id, $run->business_date),
                ]));
        }
    }

    public function summary(LeaveRequest $leave): string
    {
        $type = LeaveRequest::TYPES[$leave->type] ?? $leave->type;

        return "Leave: {$leave->user->name}, {$type}, {$leave->start_date->format('d M')} to {$leave->end_date->format('d M Y')}. Replacement: {$leave->replacement->name}.";
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
