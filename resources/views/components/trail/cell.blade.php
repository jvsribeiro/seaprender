@props(['level' => null, 'bare' => false])

{{-- The number is always there, so the colour only repeats it. "bare" is for a cell beside the written level. --}}
<span {{ $attributes->class(['trail-cell', 'trail-cell-empty' => $level === null]) }} @if ($level) data-level="{{ $level->value }}" title="{{ $level->label() }}" @endif>@if ($level){{ $level->value }}@unless ($bare)<span class="sr-only"> {{ $level->label() }}</span>@endunless @else<span aria-hidden="true">–</span><span class="sr-only">Sem avaliação</span>@endif</span>
