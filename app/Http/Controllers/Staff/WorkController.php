<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Occ\ChecklistRun;
use App\Models\Occ\ChecklistRunItem;
use App\Models\Occ\OccTask;
use App\Services\Occ\OccAccess;
use App\Services\Occ\OccWorkService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WorkController extends Controller
{
    public function __construct(private OccAccess $access, private OccWorkService $work) {}

    public function today(Request $request): Response
    {
        $user = $request->user();
        $floor = $user->hasAnyRole(OccAccess::FLOOR_ROLES);

        // Yesterday stays visible so a closing window that passed midnight is not lost.
        $runs = $floor ? ChecklistRun::with('branch')
            ->whereIn('branch_id', $user->activeBranchIds())
            ->where(fn ($q) => $q->whereDate('business_date', today())
                ->orWhere(fn ($q) => $q->whereDate('business_date', today()->subDay())->whereNull('submitted_at')))
            ->orderBy('business_date')->orderBy('deadline_at')->get() : collect();

        $tasks = $floor ? $this->access->visibleTasks($user)->with(['branch', 'assignee'])
            ->where(fn ($q) => $q->whereDate('business_date', today())->orWhereIn('status', ['due', 'overdue']))
            ->orderBy('due_at')->limit(100)->get() : collect();

        return Inertia::render('staff/today', [
            'checklists' => $runs->map(fn (ChecklistRun $r) => [
                'id' => $r->id,
                'name' => $r->name,
                'branch' => $r->branch->name,
                'deadline' => $r->deadline_at->format('d M, H:i'),
                'submitted' => $r->submitted_at !== null,
                'late' => $r->is_late,
                'cover' => $r->cover_note,
            ])->values(),
            'tasks' => $tasks->map(fn (OccTask $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'branch' => $t->branch->name,
                'due' => $t->due_at->format('d M, H:i'),
                'status' => $t->status,
                'late' => $t->is_late,
                'who' => $t->assignee ? $t->assignee->name : ($t->role ? "Any {$t->role}" : ''),
                'cover' => $t->cover_note,
                'rejected' => $t->reject_reason,
            ])->values(),
        ]);
    }

    public function checklist(Request $request, ChecklistRun $run): Response
    {
        abort_unless($this->access->canViewRun($request->user(), $run), 403);
        $run->load(['branch', 'items.photos', 'submitter']);

        return Inertia::render('staff/checklist', [
            'run' => [
                'id' => $run->id,
                'name' => $run->name,
                'branch' => $run->branch->name,
                'date' => $run->business_date->format('d M Y'),
                'deadline' => $run->deadline_at->format('H:i'),
                'opens' => $run->opens_at && now()->lt($run->opens_at) ? $run->opens_at->format('H:i') : null,
                'submitted' => $run->submitted_at ? "{$run->submitter?->name}, {$run->submitted_at->format('d M H:i')}" : null,
                'late' => $run->is_late,
                'cover' => $run->cover_note,
                'items' => $run->items->map(fn (ChecklistRunItem $i) => [
                    'id' => $i->id,
                    'label' => $i->label,
                    'photo_required' => $i->photo_required,
                    'before' => $i->photos->where('kind', 'before')->count(),
                    'after' => $i->photos->where('kind', 'after')->count(),
                    'is_done' => $i->is_done,
                    'skip_reason' => $i->skip_reason,
                    'note' => $i->note,
                ])->values(),
            ],
        ]);
    }

    public function submitChecklist(Request $request, ChecklistRun $run): RedirectResponse
    {
        abort_unless($this->access->canViewRun($request->user(), $run), 403);
        $data = $request->validate([
            'items' => ['required', 'array', 'max:200'],
            'items.*.is_done' => ['boolean'],
            'items.*.skip_reason' => ['nullable', 'string', 'max:255'],
            'items.*.note' => ['nullable', 'string', 'max:255'],
        ]);

        $this->work->submitChecklist($run, $request->user(), $data['items']);

        return redirect()->route('staff.today')->with('success', 'Checklist submitted.');
    }

    public function task(Request $request, OccTask $task): Response
    {
        abort_unless($this->access->canViewTask($request->user(), $task), 403);
        $task->load(['branch', 'photos', 'submitter']);
        $fresh = $task->photos->filter(fn ($p) => $task->rejected_at === null || $p->taken_at->gt($task->rejected_at));

        return Inertia::render('staff/task', [
            'task' => [
                'id' => $task->id,
                'name' => $task->name,
                'instruction' => $task->instruction,
                'branch' => $task->branch->name,
                'due' => $task->due_at->format('d M, H:i'),
                'status' => $task->status,
                'late' => $task->is_late,
                'needs_photos' => $task->needs_photos,
                'needs_approval' => $task->needs_approval,
                'before' => $fresh->where('kind', 'before')->count(),
                'after' => $fresh->where('kind', 'after')->count(),
                'note' => $task->note,
                'rejected' => $task->reject_reason,
                'cover' => $task->cover_note,
                'submitted' => $task->submitted_at ? "{$task->submitter?->name}, {$task->submitted_at->format('d M H:i')}" : null,
                'can_work' => $task->isOpen() && $this->access->canWorkTask($request->user(), $task),
            ],
        ]);
    }

    public function submitTask(Request $request, OccTask $task): RedirectResponse
    {
        abort_unless($this->access->canWorkTask($request->user(), $task), 403);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        $this->work->submitTask($task, $request->user(), $data['note'] ?? null);

        return redirect()->route('staff.today')->with('success', 'Task submitted.');
    }
}
