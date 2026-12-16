@props(['aptitudes', 'assessments', 'from' => 1])

{{-- Opens at the newest assessment, so on a phone it is the older ones that wait for the scroll. --}}
<div {{ $attributes->class('relative overflow-x-auto') }} role="region" aria-label="Nível de cada aptidão, da avaliação {{ $from }} à {{ $from + $assessments->count() - 1 }}" tabindex="0" x-data x-init="$el.scrollLeft = $el.scrollWidth">
    <table class="trail-table">
        <thead>
            <tr>
                <th scope="col">Aptidão</th>
                @foreach ($assessments as $assessment)
                    <th scope="col" class="text-center">
                        <span class="block font-marca text-base">{{ $from + $loop->index }}</span>
                        <time class="block text-xs font-medium" datetime="{{ $assessment->assessed_on->toDateString() }}">{{ $assessment->assessed_on->format('d/m') }}</time>
                        <span class="sr-only">{{ $assessment->title }}</span>
                    </th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($aptitudes as $row)
                <tr>
                    <th scope="row">{{ $row['name'] }}</th>
                    @foreach ($assessments as $assessment)
                        <td class="text-center"><x-trail.cell :level="$row['levels'][$assessment->id] ?? null" /></td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
