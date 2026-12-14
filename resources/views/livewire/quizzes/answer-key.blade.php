<section class="answer-key card w-full text-left" aria-labelledby="gabarito-titulo" wire:key="answer-key">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 id="gabarito-titulo" class="font-marca text-2xl font-bold text-azul">Gabarito</h2>
        @if ($canManage)
            @if ($room->answers_published_at)
                <x-ui.badge>Liberado para a turma</x-ui.badge>
            @elseif ($classroom->isActive())
                <x-ui.button wire:click="publishAnswers" wire:loading.attr="disabled" wire:target="publishAnswers">Mostrar o gabarito para a turma</x-ui.button>
            @endif
        @endif
    </div>
    @if ($canManage && ! $room->answers_published_at)
        <p class="mt-1 text-sm">Só você vê por enquanto. Ao liberar, cada aluno vê as respostas certas, as explicações e o que marcou.</p>
    @endif

    <ol class="mt-4 grid gap-4">
        @foreach ($answerKey as $index => $item)
            <li class="answer-key-item" wire:key="key-{{ $index }}">
                <p class="text-sm font-semibold text-azul">
                    Pergunta {{ $index + 1 }} de {{ count($answerKey) }}
                    @if ($item['hits'] !== null)
                        · {{ $item['hits'] }} de {{ $item['answers'] }} acertaram
                    @endif
                </p>
                <p class="mt-1 whitespace-pre-line wrap-anywhere font-marca text-lg font-semibold">{{ $item['prompt'] }}</p>
                <ul class="mt-2 grid gap-1.5">
                    @foreach ($item['options'] as $optionIndex => $option)
                        @php
                            $isCorrect = $optionIndex === $item['correct'];
                            $isChosen = $optionIndex === $item['chosen'];
                        @endphp
                        <li @class(['answer-key-option', 'is-correct' => $isCorrect, 'is-wrong' => $isChosen && ! $isCorrect]) wire:key="key-{{ $index }}-{{ $optionIndex }}">
                            <span class="answer-key-mark" aria-hidden="true">{{ $isCorrect ? '✓' : ($isChosen ? '✗' : '') }}</span>
                            <span class="min-w-0 flex-1 wrap-anywhere">{{ $option }}</span>
                            @if ($isCorrect)
                                <span class="sr-only">Resposta certa.</span>
                            @endif
                            @if ($isChosen)
                                <span class="shrink-0 text-sm font-semibold">{{ $isCorrect ? 'Você acertou' : 'Sua resposta' }}</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @if ($item['chosen'] === null && ! $canManage)
                    <p class="mt-1 text-sm text-noite/75">Você não respondeu esta pergunta.</p>
                @endif
                @if ($item['explanation'])
                    <p class="mt-2 text-sm"><span class="font-semibold">Por quê:</span> {{ $item['explanation'] }}</p>
                @endif
            </li>
        @endforeach
    </ol>
</section>
