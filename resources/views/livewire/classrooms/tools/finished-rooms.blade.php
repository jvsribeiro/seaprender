<ul class="mt-2 divide-y divide-noite/10">
    @foreach ($finishedRooms as $room)
        <li class="flex flex-wrap items-center justify-between gap-2 py-2" wire:key="finished-room-{{ $room->id }}">
            <div class="min-w-0">
                <p class="wrap-anywhere font-semibold">{{ $room->title }}</p>
                <time class="text-sm" datetime="{{ $room->updated_at->toIso8601String() }}">{{ $room->updated_at->format('d/m/Y · H:i') }}</time>
            </div>
            <x-ui.button variant="secondary" :href="route('quizzes.live', $room)">Ver classificação</x-ui.button>
        </li>
    @endforeach
</ul>
