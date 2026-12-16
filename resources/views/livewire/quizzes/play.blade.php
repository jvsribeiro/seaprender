<x-classroom-theme :theme="$quiz->classroom->theme()" class="classroom-surface grid min-w-0 grid-cols-1 gap-5">
    <div>
        <x-ui.breadcrumbs :title="$quiz->title" :items="[$quiz->classroom->name => route('classrooms.show', [$quiz->classroom, 'aba' => 'quizzes'])]" />
        <x-ui.hero :title="$quiz->title" :subtitle="$quiz->description" :pixel="false" :theme="$quiz->classroom->theme()" />
    </div>

    @if ($attempt)
        <div class="card flex flex-wrap items-center gap-4" role="status">
            <x-pixel name="trophy" class="w-12 shrink-0" />
            <div class="min-w-0 flex-1">
                <p class="font-marca text-4xl font-bold leading-none tabular-nums text-azul">{{ $attempt->score }} de {{ $attempt->total }}</p>
                <p class="mt-1 font-medium">acertos</p>
            </div>
            @if (($paid !== null || $earned > 0) && ! $canManage)
                <p class="points-pill">
                    <x-pixel name="coin" class="w-5 shrink-0" />
                    @if ($paid !== null)
                        +{{ $paid }} {{ $paid === 1 ? 'SenaCoin' : 'SenaCoins' }} na lojinha
                    @else
                        +{{ $earned }} {{ $earned === 1 ? 'SenaCoin' : 'SenaCoins' }} quando o professor liberar
                    @endif
                </p>
            @endif
        </div>
    @elseif ($canManage)
        <p class="card py-3 font-medium">Esta é a visão do professor, com as respostas certas à mostra.</p>
    @elseif ($pointValue > 0)
        <p class="card flex items-center gap-3 py-3 font-medium">
            <x-pixel name="coin" class="w-7 shrink-0" />
            Este quiz vale {{ $pointValue }} {{ $pointValue === 1 ? 'SenaCoin' : 'SenaCoins' }} na lojinha. Você ganha a parte que acertar.
        </p>
    @endif

    <form wire:submit="submit" class="grid grid-cols-1 gap-5">
        @foreach ($questions as $question)
            @php($chosen = $attempt?->answers[$question->id] ?? null)
            <fieldset class="card min-w-0" wire:key="question-{{ $question->id }}" aria-describedby="prompt-{{ $question->id }}">
                <legend class="sr-only">Pergunta {{ $loop->iteration }}</legend>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="text-sm font-semibold text-azul" aria-hidden="true">Pergunta {{ $loop->iteration }} de {{ $loop->count }}</p>
                    <x-accessibility.listen :target="'prompt-'.$question->id.' options-'.$question->id.' explanation-'.$question->id" :label="'a pergunta '.$loop->iteration" />
                </div>
                <p id="prompt-{{ $question->id }}" class="mt-1 whitespace-pre-line wrap-anywhere font-marca text-lg font-semibold">{{ $question->prompt }}</p>

                <div id="options-{{ $question->id }}" class="mt-3 grid gap-2">
                    @foreach ($question->options as $optionIndex => $option)
                        @if ($attempt || $canManage)
                            <p @class([
                                'option',
                                'option-right' => $optionIndex === $question->correct_option,
                                'option-wrong' => $attempt && $chosen === $optionIndex && $optionIndex !== $question->correct_option,
                            ])>
                                <span class="min-w-0 wrap-anywhere">{{ $option }}</span>
                                @if ($optionIndex === $question->correct_option)
                                    <span class="ml-auto shrink-0 text-sm font-semibold">Correta</span>
                                @elseif ($attempt && $chosen === $optionIndex)
                                    <span class="ml-auto shrink-0 text-sm font-semibold">Sua resposta</span>
                                @endif
                            </p>
                        @else
                            <label class="option cursor-pointer" wire:key="option-{{ $question->id }}-{{ $optionIndex }}">
                                <input type="radio" class="size-5 shrink-0 accent-azul" name="question-{{ $question->id }}" value="{{ $optionIndex }}" wire:model="answers.{{ $question->id }}" required>
                                <span class="min-w-0 wrap-anywhere">{{ $option }}</span>
                            </label>
                        @endif
                    @endforeach
                </div>

                @if (($attempt || $canManage) && $question->explanation)
                    <p id="explanation-{{ $question->id }}" class="mt-3 bg-creme p-3 text-sm">{{ $question->explanation }}</p>
                @endif
            </fieldset>
        @endforeach

        @unless ($attempt || $canManage)
            @if ($quiz->classroom->isActive())
                @error('answers')
                    <p class="alert" role="alert">{{ $message }}</p>
                @enderror
                <div><x-ui.button type="submit">Enviar respostas</x-ui.button></div>
            @else
                <p class="card py-3 font-medium" role="status">A turma foi encerrada e este quiz não recebe mais respostas.</p>
            @endif
        @endunless
    </form>
</x-classroom-theme>
