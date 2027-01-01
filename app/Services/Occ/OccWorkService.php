<?php

namespace App\Services\Occ;

use App\Models\Occ\ChecklistRun;
use App\Models\Occ\OccTask;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Submitting and approving checklists and tasks. */
class OccWorkService
{
    /** @param  array<int, array{is_done?: bool, skip_reason?: ?string, note?: ?string}>  $answers keyed by run item id */
    public function submitChecklist(ChecklistRun $run, User $user, array $answers): void
    {
        DB::transaction(function () use ($run, $user, $answers): void {
            $run = ChecklistRun::query()->lockForUpdate()->findOrFail($run->id);
            if ($run->submitted_at !== null) {
                $this->fail('checklist', 'This checklist was already submitted.');
            }
            if ($run->opens_at !== null && now()->lt($run->opens_at)) {
                $this->fail('checklist', "This checklist opens at {$run->opens_at->format('H:i')}.");
            }

            foreach ($run->items()->with('photos')->get() as $item) {
                $answer = $answers[$item->id] ?? [];
                $done = (bool) ($answer['is_done'] ?? false);
                $reason = trim((string) ($answer['skip_reason'] ?? ''));

                if ($done && $item->photo_required && ($item->photos->where('kind', 'before')->isEmpty() || $item->photos->where('kind', 'after')->isEmpty())) {
                    $this->fail("items.{$item->id}", "Take the before and after photos for \"{$item->label}\" before ticking it.");
                }
                if (! $done && $reason === '') {
                    $this->fail("items.{$item->id}", "Give a reason for not ticking \"{$item->label}\".");
                }

                $item->update([
                    'is_done' => $done,
                    'skip_reason' => $done ? null : $reason,
                    'note' => trim((string) ($answer['note'] ?? '')) ?: null,
                ]);
            }

            $run->update([
                'submitted_by' => $user->id,
                'submitted_at' => now(),
                'is_late' => now()->gt($run->deadline_at),
            ]);
        });
    }

    public function submitTask(OccTask $task, User $user, ?string $note): void
    {
        DB::transaction(function () use ($task, $user, $note): void {
            $task = OccTask::query()->lockForUpdate()->findOrFail($task->id);
            if (! $task->isOpen()) {
                $this->fail('task', 'This task was already submitted.');
            }
            if ($task->needs_photos) {
                // After a rejection both photos have to be taken again.
                $fresh = $task->photos()->get()
                    ->filter(fn ($p) => $task->rejected_at === null || $p->taken_at->gt($task->rejected_at));
                foreach (['before', 'after'] as $kind) {
                    if ($fresh->where('kind', $kind)->isEmpty()) {
                        $this->fail('task', "Take the {$kind} photo before submitting.");
                    }
                }
            }

            $task->update([
                'status' => $task->needs_approval ? 'pending_approval' : 'done',
                'note' => trim((string) $note) ?: null,
                'submitted_by' => $user->id,
                'submitted_at' => now(),
                'is_late' => now()->gt($task->due_at),
                'reject_reason' => null,
            ]);
        });
    }

    public function approveTask(OccTask $task, User $admin): void
    {
        abort_unless($admin->isOccAdmin(), 403);
        $updated = OccTask::query()->whereKey($task->id)->where('status', 'pending_approval')
            ->update(['status' => 'done', 'approved_by' => $admin->id, 'approved_at' => now()]);
        if (! $updated) {
            $this->fail('task', 'This task is no longer waiting for approval.');
        }
    }

    public function rejectTask(OccTask $task, User $admin, string $reason): void
    {
        abort_unless($admin->isOccAdmin(), 403);
        if (trim($reason) === '') {
            $this->fail('reason', 'A reason is required.');
        }
        $updated = OccTask::query()->whereKey($task->id)->where('status', 'pending_approval')->update([
            'status' => now()->gt($task->due_at) ? 'overdue' : 'due',
            'rejected_at' => now(),
            'reject_reason' => trim($reason),
            'submitted_at' => null,
            'submitted_by' => null,
        ]);
        if (! $updated) {
            $this->fail('task', 'This task is no longer waiting for approval.');
        }
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
