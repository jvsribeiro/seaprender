<section
    class="tool-stage mt-4 grid grid-cols-1 gap-3 border-2 border-noite/10 bg-creme/50 p-3 sm:p-4"
    x-data="toolStage"
    x-on:fullscreenchange.window="syncFullscreen()"
    @if ($isOpen && ! $isWriting) wire:poll.5s.visible @endif
>
    @error('response')
        <p class="alert" role="alert">{{ $message }}</p>
    @enderror

    @include('livewire.classrooms.participation-head', [
        'what' => 'nuvem',
        'question' => 'Encerrar esta nuvem?',
        'consequence' => 'Os alunos não mandam mais palavras. A nuvem continua no mural, para toda a turma ver.',
        'stage' => true,
    ])

    @if ($isWriting)
        <form wire:submit="sendWords" class="grid grid-cols-1 gap-3">
            @if ($own === [])
                <p class="text-sm font-semibold">O professor tirou da nuvem o que você escreveu. Escreva outra palavra.</p>
            @endif
            <fieldset class="min-w-0">
                <legend class="text-sm font-semibold">Escreva de 1 a {{ \App\Livewire\Classrooms\WordCloud::MAX_WORDS }} palavras</legend>
                <div class="mt-2 grid gap-2 sm:grid-cols-3">
                    @foreach ($words as $index => $word)
                        <div wire:key="word-{{ $post->id }}-{{ $index }}">
                            <label for="palavra-{{ $post->id }}-{{ $index }}" class="sr-only">{{ $loop->iteration }}ª palavra</label>
                            <input
                                id="palavra-{{ $post->id }}-{{ $index }}"
                                type="text"
                                class="field-input"
                                maxlength="{{ \App\Livewire\Classrooms\WordCloud::MAX_LENGTH }}"
                                placeholder="{{ $loop->iteration }}ª palavra"
                                autocomplete="off"
                                wire:model="words.{{ $index }}"
                                @error("words.{$index}") aria-invalid="true" aria-describedby="palavra-{{ $post->id }}-{{ $index }}-erro" @enderror
                            >
                            @error("words.{$index}")
                                <p id="palavra-{{ $post->id }}-{{ $index }}-erro" class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p>
                            @enderror
                        </div>
                    @endforeach
                </div>
            </fieldset>
            @error('words')
                <p class="text-sm font-medium text-erro" role="alert">{{ $message }}</p>
            @enderror
            <p class="text-sm text-noite/80">A nuvem aparece sem nomes. Só o professor pode ver quem escreveu cada palavra.</p>
            <div class="flex flex-wrap items-center gap-3">
                <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="sendWords">{{ $own ? 'Salvar mudança' : 'Enviar palavras' }}</x-ui.button>
                @if ($own)
                    <button type="button" class="btn-quiet text-sm" wire:click="cancelEditing">Cancelar</button>
                @endif
            </div>
        </form>
    @elseif ($own)
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
            <p class="wrap-anywhere" role="status">Você escreveu: <strong>{{ implode(', ', $own) }}</strong>.</p>
            @if ($isOpen)
                <button type="button" class="btn-quiet text-sm text-azul" wire:click="$set('editing', true)">Mudar minhas palavras</button>
            @endif
        </div>
    @endif

    @if ($cloud !== null && ! $editing)
        <p class="tool-stage-title" x-cloak x-show="fullscreen">{{ $post->title }}</p>

        @if ($cloud->isEmpty())
            <p class="text-sm">{{ $isOpen ? 'Nenhuma palavra ainda. A nuvem cresce sozinha conforme a turma responde.' : 'Esta nuvem terminou sem palavras.' }}</p>
        @else
            <ul class="word-cloud" aria-label="Palavras da turma">
                @foreach ($cloud as $entry)
                    <li class="word-cloud-word word-cloud-size-{{ $entry['size'] }} word-cloud-tone-{{ $entry['tone'] }}" wire:key="cloud-{{ $post->id }}-{{ $entry['hash'] }}">
                        {{ $entry['word'] }}@if ($entry['count'] > 1)<span class="word-cloud-count"><span aria-hidden="true">×{{ $entry['count'] }}</span><span class="sr-only">, {{ $entry['count'] }} alunos</span></span>@endif
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($responseCount > 0)
            <p class="text-sm font-semibold" aria-live="polite">{{ $responseCount }} {{ $responseCount === 1 ? 'aluno respondeu' : 'alunos responderam' }}</p>
        @endif

        @if ($canManage)
            <p class="text-sm" x-cloak x-show="fullscreenError" role="status">O navegador recusou a tela cheia. A nuvem continua funcionando aqui.</p>
        @endif

        @if ($canManage && $cloud->isNotEmpty())
            <div class="grid gap-2" x-show="! fullscreen">
                <button type="button" class="btn-quiet justify-self-start text-sm" wire:click="$toggle('showAuthors')" aria-expanded="{{ $showAuthors ? 'true' : 'false' }}">
                    {{ $showAuthors ? 'Esconder nomes' : 'Ver quem escreveu' }}
                </button>
                @if ($showAuthors)
                    <ul class="divide-y-2 divide-noite/10 text-sm">
                        @foreach ($cloud as $entry)
                            <li class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 py-2" wire:key="authors-{{ $post->id }}-{{ $entry['hash'] }}">
                                <p class="min-w-0 flex-1 basis-48 wrap-anywhere"><span class="font-semibold">{{ $entry['word'] }}</span> <span class="text-noite/80">· {{ implode(', ', $entry['authors']) }}</span></p>
                                <x-ui.confirm title="Tirar esta palavra da nuvem?" label="Tirar" action="removeWord('{{ $entry['hash'] }}')">
                                    <x-slot:trigger>
                                        <button type="button" class="btn-quiet text-sm text-erro">Tirar<span class="sr-only"> {{ $entry['word'] }}</span></button>
                                    </x-slot:trigger>
                                    A palavra some para toda a turma. A atividade de quem escreveu continua feita.
                                </x-ui.confirm>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endif
    @endif
</section>
