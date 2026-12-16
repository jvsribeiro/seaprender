@props(['target', 'label'])

{{-- Reads parts of the page aloud: target is one id or several with spaces between them. Only shows up in browsers that can speak. --}}
<button type="button" wire:ignore {{ $attributes->class('a11y-listen a11y-speech') }} data-a11y-read="{{ $target }}" data-a11y-read-label="Ouvir">
    <span aria-hidden="true">🔊</span> <span data-a11y-read-text>Ouvir</span><span class="sr-only"> {{ $label }}</span>
</button>
