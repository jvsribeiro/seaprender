<div class="lesson-tools grid grid-cols-1 gap-5">
    @error('tools')
        <p class="alert" role="alert">{{ $message }}</p>
    @enderror
    @error('room')
        <p class="alert" role="alert">{{ $message }}</p>
    @enderror

    @if ($classroom->isActive())
        <div class="grid grid-cols-1 gap-5" x-data="lessonTools" @if ($activeRoom) data-start-tool="quiz-ao-vivo" @endif>
            <x-ui.card class="flex flex-wrap items-center justify-between gap-3">
                <div class="min-w-0">
                    <h2 class="font-marca text-xl font-semibold text-azul">Ferramentas da aula</h2>
                    <p class="mt-1 text-sm">Escolha uma ferramenta para abrir. Roleta, cronômetro, dado e placar também funcionam em tela cheia, para o projetor. A nuvem de palavras e os cartões abrem em tela cheia no mural.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" class="chip" x-bind:aria-pressed="$store.sfx.on ? 'true' : 'false'" x-on:click="$store.sfx.toggle()">
                        Som <span x-text="$store.sfx.on ? 'ligado' : 'desligado'">ligado</span>
                    </button>
                    <x-ui.button :href="route('classrooms.show', ['classroom' => $classroom, 'aba' => 'se-pergunta'])">Montar Se Pergunta</x-ui.button>
                </div>
            </x-ui.card>

            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4" role="group" aria-label="Escolha uma ferramenta">
                @foreach ($toolTiles as $tile)
                    <button
                        type="button"
                        class="tool-tile"
                        wire:key="tool-tile-{{ $tile['key'] }}"
                        aria-controls="ferramenta-{{ $tile['key'] }}"
                        aria-pressed="false"
                        x-bind:aria-pressed="tool === '{{ $tile['key'] }}'"
                        x-on:click="open('{{ $tile['key'] }}')"
                    >
                        <span class="tool-tile-icon">
                            @include('livewire.classrooms.tools.icon', ['name' => $tile['icon'], 'class' => 'w-7'])
                        </span>
                        <span class="min-w-0">
                            <span class="tool-tile-name">{{ $tile['name'] }}</span>
                            <span class="tool-tile-hint">{{ $tile['hint'] }}</span>
                            @if ($activeRoom && $tile['key'] === 'quiz-ao-vivo')
                                <span class="badge mt-1 bg-laranja text-noite">Sala aberta</span>
                            @endif
                        </span>
                    </button>
                @endforeach
            </div>

            @foreach ($toolTiles as $tile)
                <section
                    id="ferramenta-{{ $tile['key'] }}"
                    class="scroll-mt-20"
                    wire:key="tool-panel-{{ $tile['key'] }}"
                    data-tool-panel="{{ $tile['key'] }}"
                    aria-labelledby="ferramenta-{{ $tile['key'] }}-titulo"
                    x-cloak
                    x-show="tool === '{{ $tile['key'] }}'"
                >
                    @include('livewire.classrooms.tools.'.$tile['view'])
                </section>
            @endforeach
        </div>
    @else
        <x-ui.card title="Ferramentas de aula">
            <p class="mt-2 text-sm">Reative a turma para publicar participações, sortear alunos ou iniciar jogos.</p>
            @if ($activeRoom)
                <x-ui.button class="mt-3" :href="route('quizzes.live', $activeRoom)">Abrir sala existente</x-ui.button>
            @endif
        </x-ui.card>

        @if ($finishedRooms->isNotEmpty())
            <x-ui.card title="Últimas partidas">
                @include('livewire.classrooms.tools.finished-rooms')
            </x-ui.card>
        @endif
    @endif
</div>
