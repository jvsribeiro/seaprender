@props(['name', 'palette' => [], 'onLight' => false])

{{-- One-colour sprites are white for the dark menu. On a light card they take the brand blue unless the palette says otherwise. --}}
{!! \App\Support\PixelArt::svg($name, $attributes->get('class', ''), $onLight && \App\Support\PixelArt::isMonochrome($name) ? ['w' => '#004C94', ...$palette] : $palette) !!}
