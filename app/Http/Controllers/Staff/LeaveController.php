<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Occ\LeaveRequest;
use App\Services\Occ\LeaveService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class LeaveController extends Controller
{
    public function __construct(private LeaveService $leave) {}

    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('staff/leave', [
            'types' => LeaveRequest::TYPES,
            'replacements' => $this->leave->replacementOptions($user)->map->only(['id', 'name'])->values(),
            'requests' => LeaveRequest::with(['user', 'replacement'])->where('user_id', $user->id)
                ->latest()->limit(50)->get()->map(fn (LeaveRequest $l) => $this->row($l))->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(LeaveRequest::TYPES))],
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.today()->subDays(30)->toDateString()],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date', 'before:'.today()->addYear()->toDateString()],
            'reason' => ['required', 'string', 'max:500'],
            'replacement_user_id' => ['required', 'integer'],
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ], ['replacement_user_id.required' => 'Choose a replacement staff member.']);

        $path = $request->file('attachment')?->store('occ/leave', 'local');
        unset($data['attachment']);

        try {
            $this->leave->apply($request->user(), [...$data, 'attachment_path' => $path]);
        } catch (Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }

        return back()->with('success', 'Leave request sent to your replacement.');
    }

    public function approvals(Request $request): Response
    {
        $user = $request->user();
        $open = LeaveRequest::with(['user', 'replacement'])->where('status', '!=', 'approved')->where('status', '!=', 'rejected')
            ->orderBy('start_date')->get();

        return Inertia::render('staff/approvals', [
            'requests' => $open->filter(fn (LeaveRequest $l) => $this->leave->actionFor($l, $user) !== null)
                ->map(fn (LeaveRequest $l) => [
                    ...$this->row($l),
                    'step' => $this->leave->actionFor($l, $user),
                    'others_away' => $l->branch_id === null ? [] : LeaveRequest::with('user')
                        ->where('branch_id', $l->branch_id)->where('id', '!=', $l->id)
                        ->overlapping($l->start_date->toDateString(), $l->end_date->toDateString())
                        ->get()->pluck('user.name')->unique()->values(),
                ])->values(),
        ]);
    }

    public function approve(Request $request, LeaveRequest $leave): RedirectResponse
    {
        $this->leave->approve($leave, $request->user());

        return back()->with('success', 'Approved.');
    }

    public function reject(Request $request, LeaveRequest $leave): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $this->leave->reject($leave, $request->user(), $data['reason']);

        return back()->with('success', 'Rejected.');
    }

    /** Medical certificates and the like: applicant, their branch manager, owner and HQ admin. */
    public function attachment(Request $request, LeaveRequest $leave): StreamedResponse
    {
        $user = $request->user();
        abort_unless(
            $user->id === $leave->user_id || $user->isOccAdmin() || $this->leave->managers($leave)->contains('id', $user->id),
            403,
        );
        abort_unless($leave->attachment_path && Storage::disk('local')->exists($leave->attachment_path), 404);

        return Storage::disk('local')->download($leave->attachment_path);
    }

    private function row(LeaveRequest $l): array
    {
        return [
            'id' => $l->id,
            'name' => $l->user->name,
            'type' => LeaveRequest::TYPES[$l->type] ?? $l->type,
            'from' => $l->start_date->format('d M Y'),
            'to' => $l->end_date->format('d M Y'),
            'reason' => $l->reason,
            'replacement' => $l->replacement->name,
            'status' => $l->status,
            'status_label' => LeaveRequest::STATUSES[$l->status] ?? $l->status,
            'reject_reason' => $l->reject_reason,
            'has_attachment' => $l->attachment_path !== null,
        ];
    }
}
