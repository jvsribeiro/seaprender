{{-- The server draws the student; the wheel reads the remaining names from data-entries and animates to the choice. --}}
<div
    class="card tool-stage"
    x-data="studentWheel"
    data-entries="{{ json_encode($wheelEntries) }}"
    data-draw-key="{{ $drawKey }}"
    x-on:fullscreenchange.window="syncFullscreen()"
>
    @include('livewire.classrooms.tools.header', [
        'description' => 'Gire para sortear quem responde. Cada aluno sai uma vez por ciclo e os nomes aparecem abreviados.',
        'stage' => true,
    ])

    <div class="mt-4 grid grid-cols-1 items-center gap-5 lg:grid-cols-2">
        <div class="tool-wheel" wire:ignore>
            <span class="tool-wheel-pointer" aria-hidden="true"></span>
            <canvas class="tool-wheel-canvas" x-ref="canvas" role="img" aria-label="Roleta com os alunos disponíveis neste ciclo"></canvas>
        </div>

        <div class="grid min-w-0 gap-3">
            <p class="text-sm font-semibold">
                {{ $remainingStudents }} {{ $remainingStudents === 1 ? 'aluno disponível' : 'alunos disponíveis' }} neste ciclo.
            </p>
            @error('draw')
                <p class="alert" role="alert">{{ $message }}</p>
            @enderror

            <p class="font-marca text-xl font-semibold text-azul" x-cloak x-show="spinning">Girando…</p>

            <div role="status" x-show="!spinning">
                @if ($drawnName)
                    <div class="tool-result" wire:key="draw-result-{{ $drawKey }}">
                        <p class="text-sm font-semibold">Sorteado(a)</p>
                        <p class="wrap-anywhere font-marca text-4xl font-bold text-azul">{{ $drawnShortName }}</p>
                        @if ($drawnShortName !== $drawnName)
                            <p class="wrap-anywhere text-sm" x-show="!fullscreen">{{ $drawnName }}</p>
                        @endif
                    </div>
                @endif
            </div>

            <div class="flex flex-wrap gap-2">
                @if ($remainingStudents > 0)
                    <button type="button" class="btn-px btn-sm" wire:key="draw-spin" x-on:click="spin()" x-bind:disabled="spinning">
                        {{ $drawnName ? 'Girar de novo' : 'Girar roleta' }}
                    </button>
                @endif
                @if ($drawPostId)
                    <x-ui.button variant="secondary" wire:key="draw-published" x-show="!spinning" :href="route('classrooms.show', $classroom).'#post-'.$drawPostId">Ver sorteio no mural</x-ui.button>
                @elseif ($drawnName)
                    <x-ui.button variant="secondary" wire:key="draw-publish" x-show="!spinning" wire:click="publishDraw" wire:loading.attr="disabled" wire:target="publishDraw">Publicar no mural</x-ui.button>
                @endif
                @if ($drawnIds)
                    <x-ui.button variant="secondary" wire:key="draw-reset" x-show="!spinning" wire:click="resetDraw" wire:loading.attr="disabled" wire:target="resetDraw">Novo ciclo</x-ui.button>
                @endif
            </div>

            @if ($remainingStudents < 1)
                <p class="text-sm font-semibold" x-show="!spinning">
                    {{ $drawnIds ? 'Todos os alunos já saíram neste ciclo. Comece um novo ciclo para girar de novo.' : 'Ainda não há alunos matriculados para sortear.' }}
                </p>
            @endif

            @if ($pointPresets)
                <div wire:key="draw-points-{{ $drawKey }}" x-show="!spinning">
                    <p id="draw-points-label" class="text-sm font-semibold">Dar SenaCoins para {{ $drawnShortName }}</p>
                    <div class="mt-2 flex flex-wrap gap-2" role="group" aria-labelledby="draw-points-label">
                        @foreach ($pointPresets as $index => $preset)
                            {{-- A granted preset stays a button, so the keyboard focus is kept. The server ignores a repeat. --}}
                            <button
                                type="button"
                                class="chip"
                                wire:key="draw-preset-{{ $index }}"
                                wire:click="awardDrawn({{ $index }})"
                                @if (in_array($index, $awardedPresets, true)) aria-disabled="true" @endif
                            >
                                @if (in_array($index, $awardedPresets, true))
                                    <span aria-hidden="true">✓</span><span class="sr-only">Já concedido:</span>
                                @endif
                                {{ $preset['label'] }} · +{{ $preset['points'] }}
                            </button>
                        @endforeach
                    </div>
                    <p class="mt-2 text-sm">Os SenaCoins entram no saldo do aluno na lojinha.</p>
                </div>
            @endif
        </div>
    </div>
</div>
