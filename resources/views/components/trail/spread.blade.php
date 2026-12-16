@use('App\Enums\AptitudeLevel')
@props(['spread'])

{{-- One bar per aptitude, split by how many students are at each level. --}}
<ul {{ $attributes->class('trail-bars') }}>
    @foreach ($spread as $row)
        <li>
            <div class="items-baseline justify-between gap-x-3 sm:flex">
                <p class="min-w-0 font-semibold">{{ $row['name'] }}</p>
                <p class="text-sm">{{ $row['seen'] === 0 ? 'Ninguém avaliado ainda' : $row['seen'].' de '.($row['seen'] + $row['unseen']).' alunos avaliados' }}</p>
            </div>
            <svg class="trail-bar" aria-hidden="true" focusable="false">
                <rect class="trail-bar-track" y="5%" width="100%" height="90%" />
                @php($start = 0)
                @foreach (AptitudeLevel::cases() as $level)
                    @continue($row['counts'][$level->value] === 0)
                    @php($share = $row['counts'][$level->value] / $row['seen'] * 100)
                    <rect class="trail-fill trail-fill-part" data-level="{{ $level->value }}" x="{{ round($start, 2) }}%" y="5%" width="{{ round($share, 2) }}%" height="90%"><title>{{ $level->label() }}: {{ $row['counts'][$level->value] }}</title></rect>
                    @if ($share >= 8)
                        <text class="trail-fill-count" data-level="{{ $level->value }}" x="{{ round($start + $share / 2, 2) }}%" y="50%">{{ $row['counts'][$level->value] }}</text>
                    @endif
                    @php($start += $share)
                @endforeach
            </svg>
            <p class="sr-only">
                @foreach (AptitudeLevel::cases() as $level)
                    {{ $level->label() }}: {{ $row['counts'][$level->value] }}{{ $loop->last ? '.' : ',' }}
                @endforeach
            </p>
        </li>
    @endforeach
</ul>
