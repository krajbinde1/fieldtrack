<div class="space-y-3 text-sm">
    @forelse ($events as $event)
        <div>
            <div class="font-semibold">{{ str_replace('_', ' ', $event->action) }}</div>
            <div>{{ $event->note }}</div>
            <div class="text-gray-500">
                {{ $event->created_at?->format('d M Y H:i') }}
                @if ($event->actor)
                    · {{ $event->actor->name }}
                @endif
            </div>
        </div>
    @empty
        <div>No history is stored for this request.</div>
    @endforelse
</div>
