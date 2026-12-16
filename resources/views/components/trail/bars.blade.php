@props(['aptitudes'])

<ol {{ $attributes->class('trail-bars') }}>
    @foreach ($aptitudes as $row)
        @php
            [$first, $latest] = [$row['first'], $row['latest']];
            $change = match (true) {
                $latest === null => 'Ainda não apareceu em nenhuma avaliação.',
                $first->value < $latest->value => "Começou em {$first->value} e subiu para {$latest->value}.",
                $first->value > $latest->value => "Começou em {$first->value} e hoje está em {$latest->value}.",
                count($row['levels']) === 1 => 'Vista em uma avaliação.',
                collect($row['levels'])->unique()->count() > 1 => "Mudou no caminho e hoje está em {$latest->value}, como no início.",
                default => "Segue em {$latest->value} desde o início.",
            };
        @endphp
        <li>
            <div class="flex flex-wrap items-baseline justify-between gap-x-3">
                <p class="min-w-0 font-semibold"><span class="trail-number" aria-hidden="true">{{ $row['number'] }}</span> {{ $row['name'] }}</p>
                <p class="text-sm font-semibold">{{ $latest ? "{$latest->value} · {$latest->label()}" : 'Sem avaliação' }}</p>
            </div>
            <svg class="trail-bar" aria-hidden="true" focusable="false">
                <rect class="trail-bar-track" y="20%" width="100%" height="60%" />
                @if ($latest)
                    <rect class="trail-fill" data-level="{{ $latest->value }}" y="20%" width="{{ $latest->value * 25 }}%" height="60%" />
                @endif
                @foreach ([25, 50, 75] as $tick)
                    <line class="trail-bar-tick" x1="{{ $tick }}%" y1="20%" x2="{{ $tick }}%" y2="80%" />
                @endforeach
                @if ($first !== $latest)
                    <circle class="trail-dot-first" cx="{{ $first->value * 25 }}%" cy="50%" r="6" />
                @endif
            </svg>
            <p class="text-sm text-noite/80">{{ $change }}</p>
        </li>
    @endforeach
</ol>
