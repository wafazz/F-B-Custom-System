<?php

namespace App\Services\Occ;

use App\Models\Branch;
use App\Models\Occ\ChecklistRun;
use App\Models\Occ\ChecklistTemplate;
use App\Models\Occ\LeaveRequest;
use App\Models\Occ\OccTask;
use App\Models\Occ\TaskTemplate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Creates the day's checklists and tasks. Safe to run any number of times. */
class OccGenerator
{
    public function __construct(private OccSettings $settings) {}

    public function generate(?Carbon $date = null): void
    {
        $date = ($date ?? now())->copy()->startOfDay();
        $branches = Branch::query()->where('status', 'active')->get();
        $day = strtolower($date->englishDayOfWeek);
        // Checklists are for operating days only.
        $open = $branches->filter(fn (Branch $b): bool => (bool) data_get($b->operating_hours, "{$day}.enabled", true))->pluck('id');
        $branches = $branches->pluck('id');

        foreach (ChecklistTemplate::with('items')->where('is_active', true)->get() as $template) {
            if (! $this->runsOn($template->frequency, $template->weekday, $template->month_day, $date)) {
                continue;
            }
            foreach ($open as $branchId) {
                if ($template->branch_id === null || (int) $template->branch_id === (int) $branchId) {
                    $this->checklistRun($template, (int) $branchId, $date);
                }
            }
        }

        foreach (TaskTemplate::query()->where('is_active', true)->get() as $template) {
            if (! $this->runsOn($template->frequency, $template->weekday, $template->month_day, $date)) {
                continue;
            }
            foreach ($branches as $branchId) {
                if ($template->branch_id === null || (int) $template->branch_id === (int) $branchId) {
                    $this->task($template, (int) $branchId, $date);
                }
            }
        }
    }

    public function runsOn(string $frequency, ?int $weekday, ?int $monthDay, Carbon $date): bool
    {
        return match ($frequency) {
            'daily' => true,
            'weekly' => $date->dayOfWeekIso === $weekday,
            // A date past the end of the month runs on the last day.
            'monthly' => $monthDay !== null && $date->day === min($monthDay, $date->daysInMonth),
            default => false,
        };
    }

    private function checklistRun(ChecklistTemplate $template, int $branchId, Carbon $date): void
    {
        if ($template->items->isEmpty()) {
            return;
        }

        $at = fn (string $time): Carbon => $date->copy()->setTimeFromTimeString($time);

        if ($template->type === 'opening') {
            $opens = null;
            $deadline = $at($this->settings->openingDeadline());
        } else {
            $opens = $at($this->settings->closingStart());
            $deadline = $at($this->settings->closingEnd());
            if ($deadline->lte($opens)) {
                $deadline->addDay(); // window passes midnight
            }
        }

        // A template added after today's deadline starts tomorrow, not as "missed".
        if ($deadline->lt($template->created_at)) {
            return;
        }

        $exists = ChecklistRun::query()
            ->where('checklist_template_id', $template->id)
            ->where('branch_id', $branchId)
            ->whereDate('business_date', $date)
            ->exists();
        if ($exists) {
            return;
        }

        DB::transaction(function () use ($template, $branchId, $date, $opens, $deadline): void {
            $run = ChecklistRun::create([
                'checklist_template_id' => $template->id,
                'branch_id' => $branchId,
                'name' => $template->name,
                'type' => $template->type,
                'business_date' => $date->toDateString(),
                'opens_at' => $opens,
                'deadline_at' => $deadline,
                'cover_note' => $this->branchCoverNote($branchId, $date),
            ]);
            foreach ($template->items as $item) {
                $run->items()->create([
                    'label' => $item->label,
                    'photo_required' => $item->photo_required,
                    'sort_order' => $item->sort_order,
                ]);
            }
        });
    }

    private function task(TaskTemplate $template, int $branchId, Carbon $date): void
    {
        $exists = OccTask::query()
            ->where('task_template_id', $template->id)
            ->where('branch_id', $branchId)
            ->whereDate('business_date', $date)
            ->exists();
        if ($exists) {
            return;
        }

        $dueAt = $date->copy()->setTimeFromTimeString($template->due_time);
        if ($dueAt->lt($template->created_at)) {
            return;
        }

        $userId = $template->assignee_user_id;
        // A named person only gets the task at a branch they work at.
        if ($userId !== null && ! in_array($branchId, $template->assignee?->activeBranchIds() ?? [], true)) {
            if ($template->assignee_role === null) {
                return;
            }
            $userId = null;
        }

        $coverNote = null;
        if ($userId !== null) {
            $leave = LeaveRequest::with(['user', 'replacement'])
                ->where('user_id', $userId)->where('status', 'approved')
                ->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date)
                ->first();
            if ($leave) {
                $userId = $leave->replacement_user_id;
                $coverNote = "{$leave->replacement->name} covering {$leave->user->name}";
            }
        }

        OccTask::create([
            'task_template_id' => $template->id,
            'branch_id' => $branchId,
            'user_id' => $userId,
            'role' => $template->assignee_role,
            'name' => $template->name,
            'instruction' => $template->instruction,
            'needs_photos' => $template->needs_photos,
            'needs_approval' => $template->needs_approval,
            'business_date' => $date->toDateString(),
            'due_at' => $dueAt,
            'status' => 'due',
            'cover_note' => $coverNote,
        ]);
    }

    public function branchCoverNote(int $branchId, Carbon $date): ?string
    {
        $note = LeaveRequest::with(['user', 'replacement'])
            ->where('branch_id', $branchId)->where('status', 'approved')
            ->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date)
            ->get()
            ->map(fn (LeaveRequest $l): string => "{$l->replacement->name} covering {$l->user->name}")
            ->implode(', ');

        return $note === '' ? null : mb_strimwidth($note, 0, 250, '…');
    }
}
