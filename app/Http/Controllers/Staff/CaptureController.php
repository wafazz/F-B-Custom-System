<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Occ\CapturePhoto;
use App\Models\Occ\ChecklistRunItem;
use App\Models\Occ\OccTask;
use App\Services\Occ\OccAccess;
use App\Services\Occ\PhotoStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Live capture: the app asks for a one-time token when the camera opens, then
 * sends the frame with it. The server sets the time; the phone's clock is ignored.
 */
class CaptureController extends Controller
{
    private const TOKEN_SECONDS = 180;

    public function __construct(private OccAccess $access) {}

    public function token(Request $request): JsonResponse
    {
        $data = $request->validate([
            'subject' => ['required', Rule::in(['item', 'task'])],
            'id' => ['required', 'integer'],
            'kind' => ['required', Rule::in($request->input('subject') === 'task' ? ['before', 'after'] : ['item'])],
        ]);
        $this->subject($request, $data['subject'], (int) $data['id']);

        $token = Str::random(40);
        Cache::put("occ.capture.{$token}", [...$data, 'user' => $request->user()->id], self::TOKEN_SECONDS);

        return response()->json(['token' => $token]);
    }

    public function store(Request $request, PhotoStore $store): JsonResponse
    {
        $request->validate([
            'token' => ['required', 'string', 'size:40'],
            'photo' => ['required', 'file', 'mimetypes:image/jpeg', 'max:5120'],
        ]);

        // pull() makes the token single use.
        $claim = Cache::pull('occ.capture.'.$request->string('token'));
        if (! $claim || $claim['user'] !== $request->user()->id) {
            throw ValidationException::withMessages(['photo' => 'The camera session expired. Please take the photo again.']);
        }

        [$subject, $branch, $reference] = $this->subject($request, $claim['subject'], (int) $claim['id']);

        $path = $store->store($request->file('photo'), [
            now()->format('d M Y H:i:s'),
            "{$branch} | {$request->user()->name}",
            $reference.($claim['kind'] === 'item' ? '' : ' | '.strtoupper($claim['kind'])),
        ]);

        $subject->photos()->create([
            'kind' => $claim['kind'],
            'path' => $path,
            'taken_by' => $request->user()->id,
            'taken_at' => now(),
        ]);

        return response()->json(['ok' => true]);
    }

    /** Owner and HQ admin only. */
    public function show(Request $request, CapturePhoto $photo): StreamedResponse
    {
        abort_unless($request->user()->isOccAdmin(), 403);
        abort_unless(Storage::disk('local')->exists($photo->path), 404);

        return Storage::disk('local')->response($photo->path, null, ['Cache-Control' => 'private, max-age=3600']);
    }

    /** @return array{0: ChecklistRunItem|OccTask, 1: string, 2: string} */
    private function subject(Request $request, string $type, int $id): array
    {
        if ($type === 'item') {
            $item = ChecklistRunItem::with('run.branch')->findOrFail($id);
            abort_unless($this->access->canViewRun($request->user(), $item->run), 403);
            abort_if($item->run->submitted_at !== null, 403, 'Already submitted.');

            return [$item, $item->run->branch->name, "CL-{$item->run->id}-{$item->id}"];
        }

        $task = OccTask::with('branch')->findOrFail($id);
        abort_unless($this->access->canWorkTask($request->user(), $task), 403);
        abort_unless($task->isOpen(), 403, 'Already submitted.');

        return [$task, $task->branch->name, "TASK-{$task->id}"];
    }
}
