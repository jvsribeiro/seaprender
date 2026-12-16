<x-classroom-theme :theme="$classroom->theme()" class="classroom-surface">
    <x-ui.page-header
        :title="$gameId ? 'Editar jogo' : 'Montar Se Pergunta'"
        :breadcrumbs="[$classroom->name => route('classrooms.show', ['classroom' => $classroom, 'aba' => 'se-pergunta'])]"
    />

    <form wire:submit="save" class="grid w-full min-w-0 max-w-4xl gap-5">
        <x-ui.card title="Conteúdo do jogo" class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2"><x-ui.input name="title" label="Nome do jogo" placeholder="Missão de revisão" maxlength="160" required /></div>
            <x-ui.input name="topic" label="Tema do conteúdo" placeholder="Frações, história, meio ambiente…" maxlength="100" />
            <x-ui.input name="seconds" label="Segundos por pergunta" type="number" min="10" max="120" required />
            <div class="sm:col-span-2">
                <label for="intro" class="mb-1 block text-sm font-semibold">Introdução da partida</label>
                <textarea id="intro" class="field-input" wire:model="intro" maxlength="500" rows="2" placeholder="Diga à turma o que ela vai jogar." @error('intro') aria-invalid="true" aria-describedby="intro-erro" @enderror></textarea>
                @error('intro') <p id="intro-erro" class="text-sm text-erro" role="alert">{{ $message }}</p> @enderror
            </div>
        </x-ui.card>

        <x-ui.card title="Aparência do jogo">
            <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div>
                    <label for="palette" class="mb-1 block text-sm font-semibold">Paleta</label>
                    <select id="palette" class="field-input" wire:model.live="palette" @error('palette') aria-invalid="true" aria-describedby="palette-erro" @enderror>
                        @foreach ($palettes as $key => $preset)
                            <option value="{{ $key }}" wire:key="game-palette-{{ $key }}">{{ $preset['label'] }}</option>
                        @endforeach
                        <option value="custom">Montar meu tema</option>
                    </select>
                    @error('palette') <p id="palette-erro" class="text-sm text-erro" role="alert">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="pattern" class="mb-1 block text-sm font-semibold">Padrão de fundo</label>
                    <select id="pattern" class="field-input" wire:model.live="pattern" @error('pattern') aria-invalid="true" aria-describedby="pattern-erro" @enderror>
                        @foreach ($patterns as $key => $motif)
                            <option value="{{ $key }}" wire:key="game-pattern-{{ $key }}">{{ $motif['label'] }}</option>
                        @endforeach
                    </select>
                    @error('pattern') <p id="pattern-erro" class="text-sm text-erro" role="alert">{{ $message }}</p> @enderror
                </div>
            </div>

            @if ($palette === 'custom')
                <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
                    @foreach (['base' => ['Cor principal', $preview['base']], 'accent' => ['Cor de destaque', $preview['accent']]] as $field => [$label, $color])
                        <div wire:key="game-color-{{ $field }}">
                            <label for="game-{{ $field }}" class="mb-1 block text-sm font-semibold">{{ $label }}</label>
                            <input id="game-{{ $field }}" type="color" class="size-11 cursor-pointer border-2 border-noite bg-white p-1" wire:model.live="{{ $field }}" value="{{ $color }}" @error($field) aria-invalid="true" aria-describedby="game-{{ $field }}-erro" @enderror>
                            @error($field) <p id="game-{{ $field }}-erro" class="text-sm text-erro" role="alert">{{ $message }}</p> @enderror
                        </div>
                    @endforeach
                </div>
            @endif

            <x-classroom-theme :theme="$preview" class="se-pergunta-stage mt-4">
                <div class="relative p-4 sm:p-6">
                    <div class="flex flex-wrap items-center gap-3">
                        <x-se-perguntar-logo class="w-36 max-w-full" />
                        <p class="game-kicker">Prévia do jogo</p>
                    </div>
                    <p class="mt-1 wrap-anywhere font-marca text-2xl font-bold">{{ $title ?: 'Seu jogo' }}</p>
                    <div class="mt-4 grid grid-cols-2 gap-2">
                        <span class="game-option" data-option="0"><span class="game-symbol" aria-hidden="true">▲</span> Alternativa A</span>
                        <span class="game-option" data-option="1"><span class="game-symbol" aria-hidden="true">◆</span> Alternativa B</span>
                    </div>
                </div>
            </x-classroom-theme>
        </x-ui.card>

        <fieldset class="points-settings card">
            <legend class="points-settings-title">
                <x-pixel name="coin" class="w-6 shrink-0" />
                SenaCoins na lojinha
            </legend>

            <div class="points-settings-grid">
                <div class="min-w-0">
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        @foreach (['pointPlayed' => 'Participar', 'pointFirst' => '1º lugar', 'pointSecond' => '2º lugar', 'pointThird' => '3º lugar'] as $field => $label)
                            <div wire:key="points-{{ $field }}">
                                <label for="{{ $field }}" class="mb-1 block text-sm font-semibold">{{ $label }}</label>
                                <input id="{{ $field }}" type="number" min="0" max="1000" inputmode="numeric" class="field-input font-marca text-lg font-bold tabular-nums" wire:model="{{ $field }}" @error($field) aria-invalid="true" aria-describedby="{{ $field }}-erro" @enderror>
                                @error($field)
                                    <p id="{{ $field }}-erro" class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p>
                                @enderror
                            </div>
                        @endforeach
                    </div>
                    <p class="mt-2 text-sm text-noite/75">Quem responde pelo menos uma pergunta ganha a participação. O pódio ganha o bônus do lugar além dela.</p>
                </div>

                <fieldset class="min-w-0">
                    <legend class="mb-1 text-sm font-semibold">Quando o aluno recebe</legend>
                    <div class="grid gap-2">
                        <label class="timing-option">
                            <input type="radio" name="pointsTiming" value="instant" wire:model="pointsTiming">
                            <span><span class="block font-semibold">Na hora</span><span class="block text-sm">Assim que a partida termina.</span></span>
                        </label>
                        <label class="timing-option">
                            <input type="radio" name="pointsTiming" value="later" wire:model="pointsTiming">
                            <span><span class="block font-semibold">Quando eu liberar</span><span class="block text-sm">Você confere o pódio e dá os SenaCoins com um clique.</span></span>
                        </label>
                    </div>
                </fieldset>
            </div>
        </fieldset>

        @includeWhen($aiEnabled, 'livewire.quizzes.ai-panel')
        @error('questions') <p class="alert" role="alert">{{ $message }}</p> @enderror
        @include('livewire.quizzes.question-fields')

        <div class="flex flex-wrap gap-3">
            <x-ui.button type="submit" wire:loading.attr="disabled">Salvar jogo</x-ui.button>
            <x-ui.button variant="secondary" :href="route('classrooms.show', ['classroom' => $classroom, 'aba' => 'se-pergunta'])">Voltar</x-ui.button>
        </div>
    </form>
</x-classroom-theme>
