{{-- Pixel icons of the tools that have no sprite in x-pixel. Any other name falls back to it. --}}
@switch($name)
    @case('wheel')
        <svg class="{{ $class }}" viewBox="0 0 12 12" shape-rendering="crispEdges" aria-hidden="true" focusable="false">
            <path fill="#071A33" d="M4 0h4v12H4zM2 1h8v10H2zM1 2h10v8H1zM0 4h12v4H0z" />
            <path fill="#004C94" d="M4 1h4v10H4zM2 2h8v8H2zM1 4h10v4H1z" />
            <path fill="#F7941D" d="M4 1h2v5H4zM2 2h4v4H2zM1 4h5v2H1zM6 6h2v5H6zM6 6h4v4H6zM6 6h5v2H6z" />
            <path fill="#071A33" d="M5 5h2v2H5z" />
        </svg>
        @break
    @case('clock')
        <svg class="{{ $class }}" viewBox="0 0 12 12" shape-rendering="crispEdges" aria-hidden="true" focusable="false">
            <path fill="#071A33" d="M4 0h4v12H4zM2 1h8v10H2zM1 2h10v8H1zM0 4h12v4H0z" />
            <path fill="#FFFFFF" d="M4 1h4v10H4zM2 2h8v8H2zM1 4h10v4H1z" />
            <path fill="#F7941D" d="M5 2h1v5H5zM5 6h4v1H5z" />
        </svg>
        @break
    @case('die')
        <svg class="{{ $class }}" viewBox="0 0 12 12" shape-rendering="crispEdges" aria-hidden="true" focusable="false">
            <path fill="#071A33" d="M0 0h12v12H0z" />
            <path fill="#FFFFFF" d="M1 1h10v10H1z" />
            <path fill="#004C94" d="M2 2h2v2H2zM8 2h2v2H8zM5 5h2v2H5zM2 8h2v2H2zM8 8h2v2H8z" />
        </svg>
        @break
    @case('podium')
        <svg class="{{ $class }}" viewBox="0 0 12 10" shape-rendering="crispEdges" aria-hidden="true" focusable="false">
            <path fill="#071A33" d="M4 0h4v10H4zM0 3h5v7H0zM7 5h5v5H7z" />
            <path fill="#F7941D" d="M5 1h2v8H5z" />
            <path fill="#004C94" d="M1 4h3v5H1z" />
            <path fill="#2E7BC4" d="M8 6h3v3H8z" />
        </svg>
        @break
    @default
        <x-pixel :name="$name" :palette="['w' => 'currentColor']" :class="$class" />
@endswitch
