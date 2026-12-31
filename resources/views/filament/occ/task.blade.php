<div class="space-y-3 text-sm">
    @if ($task->instruction)<p>{{ $task->instruction }}</p>@endif
    <p>Due {{ $task->due_at->format('d M H:i') }}. {{ $task->submitted_at ? 'Submitted '.$task->submitted_at->format('d M H:i') : 'Not submitted' }}{{ $task->is_late ? ' (Late)' : '' }}</p>
    @if ($task->note)<p>Note: {{ $task->note }}</p>@endif
    @if ($task->reject_reason)<p>Rejected: {{ $task->reject_reason }}</p>@endif
    @include('filament.occ.photos', ['photos' => $task->photos])
</div>
