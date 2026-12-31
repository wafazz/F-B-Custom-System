<div style="display:flex;flex-wrap:wrap;gap:.5rem">
    @foreach ($photos as $photo)
        <a href="{{ route('staff.photo', $photo) }}" target="_blank" rel="noopener">
            <img src="{{ route('staff.photo', $photo) }}" alt="{{ $photo->kind }} photo" loading="lazy" style="width:10rem;border-radius:.375rem">
            <span class="text-xs">{{ ucfirst($photo->kind) }}, {{ $photo->taken_at->format('d M H:i') }}</span>
        </a>
    @endforeach
</div>
