@props(['mode' => 'closing', 'name' => null])

{{--
    Pixel curtain between the access pages and the platform. "closing" waits hidden on the login page and covers
    the screen when the form is sent; "opening" starts covered on the first page after the login and clears it.
--}}
<div {{ $attributes->class(['stage-curtain', 'is-opening' => $mode === 'opening']) }} aria-hidden="true" @if ($mode === 'closing') data-stage-curtain @endif>
    @for ($row = 0; $row < 6; $row++)
        @for ($column = 0; $column < 8; $column++)
            <i style="--order: {{ $row + $column }}; --shade: {{ ($row + $column) % 2 === 0 ? 'var(--color-azul)' : 'var(--color-azul-fundo)' }}"></i>
        @endfor
    @endfor
    <p class="stage-curtain-label">
        @if ($mode === 'opening')
            <span>Fase iniciada!</span>
            @if ($name)
                <span class="stage-curtain-name">Boas-vindas, {{ $name }}!</span>
            @endif
        @else
            <span>Carregando a fase…</span>
        @endif
    </p>
</div>
