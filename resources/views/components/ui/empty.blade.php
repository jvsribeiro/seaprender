@props(['title', 'sprite' => 'chest'])

@php
    // One-colour sprites are drawn in white for the dark menu, so on a card they take the brand blue.
    $palette = in_array($sprite, ['eye', 'clipboard', 'home', 'book', 'lens', 'users', 'scroll', 'check'], true) ? ['w' => '#004C94'] : [];
@endphp

<div {{ $attributes->class('grid justify-items-center gap-3 px-4 py-10 text-center') }}>
    <x-pixel :name="$sprite" class="w-14" :palette="$palette" />
    <p class="font-marca text-lg font-semibold text-azul">{{ $title }}</p>
    @if ($slot->isNotEmpty())
        <div class="max-w-sm">{{ $slot }}</div>
    @endif
</div>
