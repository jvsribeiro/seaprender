@props(['student' => null, 'totals' => [], 'name' => null, 'completed' => null, 'total' => null])

@php
    $name ??= $student->name;
    $total ??= array_sum($totals);
    $completed ??= collect($totals)->keys()->sum(fn (string $kind) => (int) ($student->{$kind.'_count'} ?? 0));
    $completed = min($total, $completed);
@endphp

<div {{ $attributes->class('mt-1 grid max-w-64 gap-1') }}>
    @if ($total > 0)
        <progress class="h-2.5 w-full accent-azul" value="{{ $completed }}" max="{{ $total }}" aria-label="Progresso de {{ $name }}"></progress>
        <span class="text-sm font-medium text-noite/80">{{ $completed }} de {{ $total }} participações concluídas</span>
    @else
        <span class="text-sm font-medium text-noite/80">Sem participações disponíveis</span>
    @endif
</div>
