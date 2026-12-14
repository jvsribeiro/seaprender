<x-classroom-theme :theme="$quiz->classroom->theme()" class="classroom-surface">
    <x-ui.page-header :title="$quiz->title" subtitle="Resultados" :breadcrumbs="[$quiz->classroom->name => route('classrooms.show', [$quiz->classroom, 'aba' => 'quizzes'])]" />

    <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
        <x-ui.stat label="Responderam" :value="$attempts->count().' de '.$students->count()" sprite="star" />
        <x-ui.stat label="Média de acertos" :value="$attempts->isEmpty() ? '-' : round($attempts->avg('score'), 1)" sprite="trophy" />
        <x-ui.stat label="Perguntas" :value="$questions->count()" sprite="chest" />
    </div>

    <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
        <form wire:submit="savePoints" class="card lg:col-span-2">
            <x-points-settings
                value-hint="O aluno ganha a parte que acertou: num quiz que vale 10 SenaCoins, quem acerta 8 de 10 perguntas ganha 8."
                instant-hint="Quem responder daqui para a frente recebe assim que enviar."
                later-hint="Ninguém recebe até você clicar em Dar SenaCoins agora."
            >
                <div class="mt-4 flex flex-wrap items-center gap-3">
                    @if ($quiz->classroom->isActive())
                        <x-ui.button type="submit" variant="secondary" wire:loading.attr="disabled" wire:target="savePoints">Salvar SenaCoins</x-ui.button>
                    @endif
                    @if ($waiting > 0 && $quiz->classroom->isActive())
                        <x-ui.button wire:click="releasePoints" wire:loading.attr="disabled" wire:target="releasePoints">Dar SenaCoins agora</x-ui.button>
                        <span class="text-sm font-semibold" role="status">{{ $waiting === 1 ? '1 aluno esperando os SenaCoins' : "{$waiting} alunos esperando os SenaCoins" }}</span>
                    @elseif ($waiting > 0)
                        <span class="text-sm" role="status">{{ $waiting === 1 ? '1 aluno esperando os SenaCoins' : "{$waiting} alunos esperando os SenaCoins" }}. Reabra a turma para dar os SenaCoins.</span>
                    @elseif ($attempts->isNotEmpty())
                        <span class="text-sm" role="status">Todos que responderam já receberam os SenaCoins.</span>
                    @endif
                </div>
            </x-points-settings>
        </form>
        <x-ui.card title="Alunos">
            @if ($students->isEmpty())
                <x-ui.empty title="Ninguém matriculado ainda" sprite="coin" />
            @else
                <ul class="mt-2 divide-y-2 divide-noite/10">
                    @foreach ($students as $student)
                        <li class="flex items-center justify-between gap-3 py-2" wire:key="student-{{ $student->id }}">
                            <span class="min-w-0 truncate font-semibold">{{ $student->name }}</span>
                            @if ($attempts->has($student->id))
                                <span class="shrink-0 tabular-nums">
                                    {{ $attempts[$student->id]->score }} de {{ $attempts[$student->id]->total }}
                                    <span @class(['ml-2 text-sm font-semibold', 'text-azul' => isset($paid[$student->id]), 'text-noite/70' => ! isset($paid[$student->id])])>
                                        {{ isset($paid[$student->id]) ? '+'.$paid[$student->id].' SenaCoins' : 'sem SenaCoins ainda' }}
                                    </span>
                                </span>
                            @else
                                <span class="shrink-0 text-noite/75">Não respondeu</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.card>

        <x-ui.card title="Acertos por pergunta">
            <ol class="mt-2 grid gap-3">
                @foreach ($questions as $question)
                    <li wire:key="question-{{ $loop->index }}">
                        <p class="wrap-anywhere font-medium">{{ $loop->iteration }}. {{ $question['prompt'] }}</p>
                        <p class="text-sm">{{ $question['hits'] }} de {{ $attempts->count() }} acertaram</p>
                    </li>
                @endforeach
            </ol>
        </x-ui.card>
    </div>
</x-classroom-theme>
