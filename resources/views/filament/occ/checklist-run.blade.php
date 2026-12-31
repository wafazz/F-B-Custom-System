<div class="space-y-3 text-sm">
    <p>{{ $run->submitted_at ? 'Submitted '.$run->submitted_at->format('d M H:i') : 'Not submitted' }}{{ $run->is_late ? ' (Late)' : '' }}</p>
    @foreach ($run->items as $item)
        <div class="space-y-1 border-b border-gray-200 pb-2 dark:border-gray-700">
            <p class="font-medium">{{ $item->is_done ? '✔' : '✘' }} {{ $item->label }}</p>
            @if ($item->skip_reason)<p>Reason: {{ $item->skip_reason }}</p>@endif
            @if ($item->note)<p>Note: {{ $item->note }}</p>@endif
            @include('filament.occ.photos', ['photos' => $item->photos])
        </div>
    @endforeach
</div>
