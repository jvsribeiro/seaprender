{{-- Key of the two moments, shared by the map and the bars. --}}
<ul {{ $attributes->class('flex flex-wrap gap-x-5 gap-y-1 text-sm') }}>
    <li class="flex items-center gap-2">
        <svg class="trail-key" viewBox="0 0 28 14" aria-hidden="true"><line class="trail-outline-first" x1="0" y1="7" x2="28" y2="7" /><circle class="trail-dot-first" cx="14" cy="7" r="5" /></svg>
        Início
    </li>
    <li class="flex items-center gap-2">
        <svg class="trail-key" viewBox="0 0 28 14" aria-hidden="true"><line class="trail-outline-latest" x1="0" y1="7" x2="28" y2="7" /><circle class="trail-dot-latest" cx="14" cy="7" r="5" /></svg>
        Hoje
    </li>
</ul>
