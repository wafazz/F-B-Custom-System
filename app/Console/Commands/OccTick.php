<?php

namespace App\Console\Commands;

use App\Models\Occ\ChecklistRun;
use App\Models\Occ\OccTask;
use App\Models\User;
use App\Services\Occ\OccGenerator;
use App\Services\Occ\OccNotifier;
use App\Services\Occ\OccSettings;
use Illuminate\Console\Command;

class OccTick extends Command
{
    protected $signature = 'occ:tick';

    protected $description = 'Create today\'s checklists and tasks, send reminders and mark late work';

    public function handle(OccGenerator $generator, OccNotifier $notifier, OccSettings $settings): int
    {
        $generator->generate();

        $now = now();
        $soon = $now->copy()->addMinutes($settings->reminderMinutes());

        $runs = ChecklistRun::with('branch')->whereNull('submitted_at')->whereNull('reminded_at')
            ->where('deadline_at', '>', $now)->where('deadline_at', '<=', $soon)->get();
        foreach ($runs as $run) {
            $notifier->users(
                $this->branchStaff($run->branch_id, ['branch_manager', 'cashier', 'barista']),
                "Reminder: {$run->name} ({$run->branch->name}) is due at {$run->deadline_at->format('H:i')}.",
            );
            $run->update(['reminded_at' => $now]);
        }

        $tasks = OccTask::with(['branch', 'assignee'])->where('status', 'due')->whereNull('reminded_at')
            ->where('due_at', '>', $now)->where('due_at', '<=', $soon)->get();
        foreach ($tasks as $task) {
            $users = collect($task->assignee ? [$task->assignee] : []);
            if ($task->role) {
                $users = $users->merge($this->branchStaff($task->branch_id, [$task->role]));
            }
            $notifier->users($users, "Reminder: task \"{$task->name}\" ({$task->branch->name}) is due at {$task->due_at->format('H:i')}.");
            $task->update(['reminded_at' => $now]);
        }

        OccTask::query()->where('status', 'due')->where('due_at', '<', $now)
            ->update(['status' => 'overdue', 'is_late' => true]);

        $missed = ChecklistRun::with('branch')->whereNull('submitted_at')->whereNull('alerted_at')
            ->where('deadline_at', '<', $now)->get();
        foreach ($missed as $run) {
            // Claim first, so an overlapping tick cannot send the alert twice.
            $claimed = ChecklistRun::query()->whereKey($run->id)->whereNull('alerted_at')->whereNull('submitted_at')
                ->update(['alerted_at' => $now, 'is_late' => true]);
            // Very old runs (server was down) are marked late without a flood of messages.
            if ($claimed && $run->deadline_at->gt($now->copy()->subDay())) {
                $notifier->missedChecklist("Checklist not completed: {$run->name}, {$run->branch->name}, {$run->business_date->format('d M Y')} (deadline {$run->deadline_at->format('H:i')}).");
            }
        }

        return self::SUCCESS;
    }

    /** @param  list<string>  $roles */
    private function branchStaff(int $branchId, array $roles)
    {
        return User::role($roles)
            ->whereHas('branches', fn ($q) => $q->where('branches.id', $branchId)->where('branch_staff.is_active', true))
            ->get();
    }
}
