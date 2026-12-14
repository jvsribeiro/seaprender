{{-- Client only dice. --}}
<div class="card tool-stage" wire:ignore x-data="lessonDice" x-on:fullscreenchange.window="syncFullscreen()">
    @include('livewire.classrooms.tools.header', [
        'description' => 'Role um dado para decidir a ordem, sortear uma questão ou animar um jogo.',
        'stage' => true,
    ])

    <div class="tool-die mt-5" aria-hidden="true" x-bind:class="{ 'tool-die-rolling': rolling }">
        <template x-if="sides === 6 && value !== null">
            <span class="tool-pips">
                <template x-for="cell in 9" x-bind:key="cell">
                    <span x-bind:class="{ 'tool-pip-on': hasPip(cell - 1) }"></span>
                </template>
            </span>
        </template>
        <template x-if="sides !== 6 || value === null">
            <span x-text="value ?? '?'">?</span>
        </template>
    </div>
    <p class="mt-4 min-h-7 text-center font-marca text-xl font-semibold text-azul" aria-hidden="true">
        <span x-cloak x-show="value !== null && !rolling">Saiu <span x-text="value"></span></span>
    </p>
    <p class="sr-only" role="status" x-text="rolling || value === null ? '' : 'Saiu ' + value + ' no dado de ' + sides + ' lados.'"></p>

    <div class="mt-3 flex justify-center">
        <button type="button" class="btn-px btn-sm" x-on:click="roll()" x-bind:disabled="rolling">Rolar dado</button>
    </div>

    <div class="mt-5 border-t-2 border-noite/10 pt-4" x-show="!fullscreen">
        <p id="dice-sides-label" class="text-sm font-semibold">Lados do dado</p>
        <div class="mt-2 flex flex-wrap gap-2" role="group" aria-labelledby="dice-sides-label">
            @foreach ([4, 6, 8, 10, 12, 20] as $sides)
                <button
                    type="button"
                    class="chip"
                    aria-pressed="{{ $sides === 6 ? 'true' : 'false' }}"
                    x-bind:aria-pressed="sides === {{ $sides }}"
                    x-bind:disabled="rolling"
                    x-on:click="choose({{ $sides }})"
                >{{ $sides }} lados</button>
            @endforeach
        </div>
        <p class="mt-3 text-sm" x-cloak x-show="history.length > 0">
            Últimas jogadas:
            <template x-for="(entry, index) in history" x-bind:key="index">
                <span class="font-semibold" x-text="entry.value + ' (d' + entry.sides + ')' + (index < history.length - 1 ? ', ' : '')"></span>
            </template>
        </p>
    </div>
</div>
