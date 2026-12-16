@props(['aptitudes'])

{{-- The bars are the main reading. The map beside them shows the same levels as a shape, when there are enough aptitudes. --}}
<div {{ $attributes->class('trail-charts') }}>
    <div class="trail-charts-grid">
        <x-trail.map :aptitudes="$aptitudes" />
        <x-trail.bars :aptitudes="$aptitudes" />
    </div>
</div>
