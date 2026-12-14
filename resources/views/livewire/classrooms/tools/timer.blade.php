{{-- Client only countdown. --}}
<div class="card tool-stage" wire:ignore x-data="lessonTimer" x-on:fullscreenchange.window="syncFullscreen()">
    @include('livewire.classrooms.tools.header', [
        'description' => 'Marque o tempo de uma atividade. Os últimos 10 segundos ficam em destaque.',
        'stage' => true,
    ])

    <p
        class="tool-digits mt-4"
        role="timer"
        aria-live="off"
        x-text="display()"
        x-bind:class="{ 'tool-digits-alert': finished || low(), 'tool-digits-pulse': low() && running }"
    >05:00</p>
    <p class="mt-2 text-center font-marca text-xl font-semibold text-erro" x-cloak x-show="finished">Tempo esgotado!</p>
    <p class="sr-only" role="status" x-text="finished ? 'Tempo esgotado.' : ''"></p>

    <div class="mt-4 flex flex-wrap justify-center gap-2">
        <button
            type="button"
            class="btn-px btn-sm"
            x-on:click="running ? pause() : start()"
            x-text="running ? 'Pausar' : (remainingMs > 0 && remainingMs < total * 1000 ? 'Continuar' : 'Iniciar')"
        >Iniciar</button>
        <button type="button" class="btn-px btn-sm btn-secondary" x-on:click="reset()">Reiniciar</button>
    </div>

    <div class="mt-5 grid gap-4 border-t-2 border-noite/10 pt-4 sm:grid-cols-2" x-show="!fullscreen">
        <div>
            <p id="timer-presets-label" class="text-sm font-semibold">Tempos prontos</p>
            <div class="mt-2 flex flex-wrap gap-2" role="group" aria-labelledby="timer-presets-label">
                @foreach ([1, 3, 5, 10] as $minutes)
                    <button
                        type="button"
                        class="chip"
                        aria-pressed="false"
                        x-bind:aria-pressed="total === {{ $minutes * 60 }}"
                        x-on:click="choose({{ $minutes * 60 }})"
                    >{{ $minutes }} min</button>
                @endforeach
            </div>
        </div>

        <form class="flex flex-wrap items-end gap-2" x-on:submit.prevent="applyCustom()">
            <div>
                <label for="timer-minutes" class="mb-1 block text-sm font-semibold">Minutos</label>
                <input id="timer-minutes" class="field-input w-24" type="number" inputmode="numeric" min="0" max="180" x-model="minutes">
            </div>
            <div>
                <label for="timer-seconds" class="mb-1 block text-sm font-semibold">Segundos</label>
                <input id="timer-seconds" class="field-input w-24" type="number" inputmode="numeric" min="0" max="59" x-model="seconds">
            </div>
            <button type="submit" class="btn-px btn-sm btn-secondary">Definir tempo</button>
        </form>
    </div>
</div>
