@use('App\Support\AptitudeMap')
@props(['aptitudes'])

@php($map = AptitudeMap::draw($aptitudes))

@if ($map)
    <div {{ $attributes->class('trail-map') }}>
        <svg viewBox="0 0 {{ AptitudeMap::WIDTH }} {{ AptitudeMap::HEIGHT }}" role="img" aria-label="Mapa com {{ count($map['axes']) }} aptidões. O nível de cada uma está escrito na lista de barras.">
            @foreach (array_reverse($map['rings']) as $ring)
                <polygon class="trail-map-ring" points="{{ $ring['points'] }}" />
            @endforeach
            @foreach ($map['axes'] as $axis)
                <line class="trail-map-axis" x1="{{ AptitudeMap::WIDTH / 2 }}" y1="{{ AptitudeMap::HEIGHT / 2 }}" x2="{{ $axis['x'] }}" y2="{{ $axis['y'] }}" />
            @endforeach

            @if ($map['moved'])
                <polygon class="trail-outline-first" points="{{ AptitudeMap::path($map['first']) }}" />
            @endif
            <polygon class="trail-outline-latest trail-map-area" points="{{ AptitudeMap::path($map['latest']) }}" />
            @if ($map['moved'])
                @foreach ($map['first'] as $point)
                    <circle class="trail-dot-first" cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="4.5" />
                @endforeach
            @endif
            @foreach ($map['latest'] as $point)
                <circle class="trail-dot-latest" cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="4.5" />
            @endforeach

            @foreach ($map['rings'] as $ring)
                <text class="trail-map-level" x="{{ $ring['x'] + 7 }}" y="{{ $ring['y'] - 1 }}">{{ $ring['level']->value }}</text>
            @endforeach
            @foreach ($map['axes'] as $axis)
                <circle class="trail-map-number" cx="{{ $axis['numberX'] }}" cy="{{ $axis['numberY'] }}" r="11" />
                <text class="trail-map-digit" x="{{ $axis['numberX'] }}" y="{{ $axis['numberY'] + 4.5 }}">{{ $axis['number'] }}</text>
                <text class="trail-map-name" text-anchor="{{ $axis['anchor'] }}">
                    @foreach ($axis['name'] as $line)
                        <tspan x="{{ $axis['nameX'] }}" y="{{ $line['y'] }}">{{ $line['text'] }}</tspan>
                    @endforeach
                </text>
            @endforeach
        </svg>
    </div>
@endif
