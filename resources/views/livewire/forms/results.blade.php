@use('App\Enums\FormQuestionType')

<x-classroom-theme :theme="$classroom->theme()" class="classroom-surface form-surface">
    <x-ui.page-header :title="$form->title" subtitle="Respostas do formulário" :breadcrumbs="[$classroom->name => route('classrooms.show', [$classroom, 'aba' => 'formularios'])]">
        <x-slot:actions>
            <x-ui.badge :tone="$form->isPublished() ? 'blue' : 'muted'">{{ $form->status->label() }}</x-ui.badge>
            <x-ui.button variant="secondary" :href="route('forms.show', $form)">Prévia</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
        <x-ui.stat label="Responderam" :value="$answeredCount.' de '.$studentCount" sprite="check" />
        <x-ui.stat label="Ainda faltam" :value="max(0, $studentCount - $answeredCount)" sprite="users" />
        <x-ui.stat label="Com possível colagem" :value="$flaggedCount" sprite="eye" />
    </div>

    @if ($hasText && $form->allow_paste)
        <div class="card mb-6 py-3 text-sm">
            <p class="font-semibold text-azul">Copiar e colar liberados</p>
            <p class="mt-1">Neste formulário os alunos podem colar texto nas respostas, então quem envia não recebe o aviso “Possível colagem”. Se você bloquear de novo no editor, o aviso volta a valer para as próximas respostas.</p>
        </div>
    @elseif ($hasText)
        <div class="card mb-6 py-3 text-sm">
            <p class="font-semibold text-azul">Sobre o aviso “Possível colagem”</p>
            <p class="mt-1">Nos campos de texto, o navegador do aluno bloqueia colar, copiar e arrastar texto. Nenhuma página consegue impedir a colagem por completo. Por isso o aviso aparece quando o navegador registrou uma tentativa de colar ou quando o texto é maior do que o que foi digitado no campo. É um sinal para conversar com o aluno, não uma prova.</p>
        </div>
    @endif

    <form wire:submit="savePoints" class="card mb-6">
        <x-points-settings
            value-hint="Cada aluno que enviar recebe este valor. Em Por aluno, você pode dar outro valor depois de ler."
            instant-hint="Assim que o aluno envia as respostas."
            later-hint="Você lê as respostas e dá os SenaCoins para um aluno ou para todos."
        >
            <div class="mt-4 flex flex-wrap items-center gap-3">
                @if ($classroom->isActive())
                    <x-ui.button type="submit" variant="secondary" wire:loading.attr="disabled" wire:target="savePoints">Salvar SenaCoins</x-ui.button>
                @endif
                @if ($waiting > 0 && $classroom->isActive() && $form->pointValue() > 0)
                    <x-ui.confirm title="Dar os SenaCoins a todos?" label="Dar SenaCoins" action="releaseAll">
                        <x-slot:trigger><x-ui.button>Dar {{ $form->pointValue() }} SenaCoins a quem enviou</x-ui.button></x-slot:trigger>
                        {{ $waiting === 1 ? '1 aluno recebe' : "{$waiting} alunos recebem" }} {{ $form->pointValue() }} SenaCoins agora. Quem já recebeu não ganha de novo.
                    </x-ui.confirm>
                    <span class="text-sm font-semibold" role="status">{{ $waiting === 1 ? '1 aluno esperando os SenaCoins' : "{$waiting} alunos esperando os SenaCoins" }}</span>
                @elseif ($waiting > 0 && ! $classroom->isActive())
                    <span class="text-sm" role="status">{{ $waiting === 1 ? '1 aluno esperando os SenaCoins' : "{$waiting} alunos esperando os SenaCoins" }}. Reabra a turma para dar os SenaCoins.</span>
                @elseif ($answeredCount > 0 && $waiting === 0)
                    <span class="text-sm" role="status">Todos que responderam já receberam os SenaCoins.</span>
                @endif
            </div>
        </x-points-settings>
    </form>

    <div class="mb-5 flex flex-wrap gap-2" role="group" aria-label="Como ler as respostas">        <button type="button" class="chip" aria-pressed="{{ $tab === 'resumo' ? 'true' : 'false' }}" wire:click="show('resumo')">Resumo por pergunta</button>
        <button type="button" class="chip" aria-pressed="{{ $tab === 'alunos' ? 'true' : 'false' }}" wire:click="show('alunos')">Por aluno</button>
    </div>

    @if ($student !== null)
        <div class="grid grid-cols-1 gap-5">
            <div class="card flex flex-wrap items-center justify-between gap-3">
                <div class="flex min-w-0 items-center gap-3">
                    <x-ui.avatar :name="$selected->name" />
                    <div class="min-w-0">
                        <h2 class="wrap-anywhere font-marca text-xl font-semibold text-azul">{{ $selected->name }}</h2>
                        <p class="text-sm">
                            @if ($response)
                                Enviou em {{ $response->created_at->format('d/m/Y · H:i') }}
                            @else
                                Ainda não respondeu
                            @endif
                        </p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    @if ($response?->flagged)
                        <span class="badge form-flag">Possível colagem</span>
                    @endif
                    <x-ui.button variant="secondary" wire:click="back">Voltar para a lista</x-ui.button>
                </div>
            </div>

            @if ($response && $form->pointValue() > 0)
                <div class="card points-give" wire:key="student-points">
                    <x-pixel name="coin" class="w-9 shrink-0" />
                    @if (isset($paid[$selected->id]))
                        <p class="min-w-0 flex-1 font-semibold">Recebeu +{{ $paid[$selected->id] }} {{ $paid[$selected->id] === 1 ? 'SenaCoin' : 'SenaCoins' }} por este formulário.</p>
                    @elseif ($classroom->isActive())
                        <form wire:submit="giveStudentPoints" class="flex min-w-0 flex-1 flex-wrap items-end gap-3">
                            <div>
                                <label for="studentPoints" class="mb-1 block text-sm font-semibold">SenaCoins para {{ \Illuminate\Support\Str::words($selected->name, 1, '') }}</label>
                                <input id="studentPoints" type="number" min="1" max="1000" inputmode="numeric" class="field-input w-28 font-marca text-lg font-bold tabular-nums" wire:model="studentPoints" @error('studentPoints') aria-invalid="true" aria-describedby="studentPoints-erro" @enderror>
                            </div>
                            <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="giveStudentPoints">Dar SenaCoins</x-ui.button>
                            <p class="basis-full text-sm text-noite/75">Leia as respostas e escolha quanto dar. O formulário vale {{ $form->pointValue() }}.</p>
                            @error('studentPoints') <p id="studentPoints-erro" class="basis-full text-sm font-medium text-erro" role="alert">{{ $message }}</p> @enderror
                        </form>
                    @endif
                </div>
            @endif
            @if ($response)
                @foreach ($questions as $index => $item)
                    @php
                        $answer = $response->answers[$index] ?? null;
                        $chosen = $item['type']->hasOptions() ? collect($answer)->map(fn (mixed $option): int => (int) $option)->all() : [];
                        $signal = $response->pasteSignalFor($index);
                    @endphp
                    <section class="card min-w-0" wire:key="student-answer-{{ $index }}">
                        <p class="text-sm font-semibold text-azul">Pergunta {{ $loop->iteration }} de {{ $loop->count }} <span class="font-medium text-noite/75">· {{ $item['type']->label() }}</span></p>
                        <h3 class="mt-1 whitespace-pre-line wrap-anywhere font-marca text-lg font-semibold">{{ $item['prompt'] }}</h3>

                        @if ($answer === null || $answer === [] || $answer === '')
                            <p class="mt-2 text-sm text-noite/75">Sem resposta.</p>
                        @elseif ($item['type']->hasOptions())
                            <div class="mt-3 grid gap-2">
                                @foreach ($item['options'] as $optionIndex => $option)
                                    @php($marked = in_array($optionIndex, $chosen, true))
                                    <p @class(['option', 'form-option-chosen' => $marked]) wire:key="student-answer-{{ $index }}-{{ $optionIndex }}">
                                        <span @class(['form-mark', 'form-mark-round' => $item['type'] === FormQuestionType::Choice, 'form-mark-on' => $marked]) aria-hidden="true"></span>
                                        <span class="min-w-0 wrap-anywhere">{{ $option }}</span>
                                        @if ($marked)
                                            <span class="ml-auto shrink-0 text-sm font-semibold">Marcada</span>
                                        @endif
                                    </p>
                                @endforeach
                            </div>
                        @elseif ($response->fileAt($index))
                            <x-form-file class="mt-3" :response="$response" :index="$index" preview />
                        @else
                            <p class="form-answer-text mt-3">{{ $answer }}</p>
                            @php($counter = $response->typing[$index] ?? null)
                            <p class="mt-2 text-sm text-noite/75">
                                {{ mb_strlen($answer) }} caracteres no texto ·
                                {{ $counter ? ($counter['typed'] ?? 0).' digitados no campo, segundo o navegador' : 'enviada com copiar e colar liberados' }}
                            </p>
                            @if ($signal)
                                <p class="mt-2 flex flex-wrap items-center gap-2 text-sm font-semibold">
                                    <span class="badge form-flag">Possível colagem</span>
                                    <span>{{ $signal }}</span>
                                </p>
                            @endif
                        @endif
                    </section>
                @endforeach
            @else
                <div class="card">
                    <x-ui.empty title="Sem respostas deste aluno" sprite="clipboard">
                        @if ($form->isPublished())
                            O formulário continua aberto para ele responder.
                        @else
                            O formulário não recebe mais respostas.
                        @endif
                    </x-ui.empty>
                </div>
            @endif
        </div>
    @elseif ($question !== null)
        @php($item = $questions[$question])
        <x-ui.card>
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0 flex-1 basis-64">
                    <p class="text-sm font-semibold text-azul">Pergunta {{ $question + 1 }} <span class="font-medium text-noite/75">· {{ $item['type']->label() }}</span></p>
                    <h2 class="mt-1 whitespace-pre-line wrap-anywhere font-marca text-xl font-semibold">{{ $item['prompt'] }}</h2>
                </div>
                <x-ui.button variant="secondary" wire:click="back">Voltar para o resumo</x-ui.button>
            </div>

            @if ($texts->isEmpty())
                <x-ui.empty title="Ninguém respondeu ainda" sprite="clipboard" />
            @else
                <ul class="mt-4 grid gap-4">
                    @foreach ($texts as $entry)
                        @php($text = $entry->answers[$question] ?? null)
                        <li class="min-w-0 border-t-2 border-noite/10 pt-4" wire:key="text-{{ $entry->id }}">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex min-w-0 flex-wrap items-center gap-2">
                                    <span class="min-w-0 wrap-anywhere font-semibold">{{ $entry->user->name }}</span>
                                    @if ($entry->pasteSignalFor($question))
                                        <span class="badge form-flag">Possível colagem</span>
                                    @endif
                                </div>
                                <button type="button" class="btn-quiet text-sm text-azul" wire:click="openStudent({{ $entry->user_id }})">Ver tudo<span class="sr-only"> o que {{ $entry->user->name }} respondeu</span></button>
                            </div>
                            @if ($entry->fileAt($question))
                                <x-form-file class="mt-2" :response="$entry" :index="$question" preview />
                            @elseif (is_string($text) && $text !== '')
                                <p class="form-answer-text mt-2">{{ $text }}</p>
                            @else
                                <p class="mt-1 text-sm text-noite/75">Sem resposta.</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
                <div class="mt-4">{{ $texts->links('components.ui.pagination') }}</div>
            @endif
        </x-ui.card>
    @elseif ($tab === 'alunos')
        <x-ui.card title="Quem respondeu e quem falta">
            <div class="mt-3 flex flex-wrap gap-2" role="group" aria-label="Filtrar alunos">
                @foreach (['todos' => 'Todos', 'responderam' => 'Responderam', 'faltam' => 'Faltam', 'colagem' => 'Possível colagem'] as $value => $label)
                    <button type="button" class="chip" aria-pressed="{{ $filter === $value ? 'true' : 'false' }}" wire:click="filterBy('{{ $value }}')" wire:key="filter-{{ $value }}">{{ $label }}</button>
                @endforeach
            </div>

            @if ($students->isEmpty())
                <x-ui.empty :title="$filter === 'todos' ? 'Ninguém matriculado ainda' : 'Nenhum aluno neste filtro'" sprite="users" />
            @else
                <ul class="mt-3 divide-y-2 divide-noite/10">
                    @foreach ($students as $entry)
                        @php($response = $sent->get($entry->id))
                        <li class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 py-2" wire:key="roster-{{ $entry->id }}">
                            <div class="flex min-w-0 flex-1 basis-48 flex-wrap items-center gap-2">
                                <span class="min-w-0 wrap-anywhere font-semibold">{{ $entry->name }}</span>
                                @if ($response?->flagged)
                                    <span class="badge form-flag">Possível colagem</span>
                                @endif
                            </div>
                            @if ($response)
                                <span class="text-sm">Enviou em {{ $response->created_at->format('d/m · H:i') }}</span>
                                <span @class(['text-sm font-semibold', 'text-azul' => isset($paid[$entry->id]), 'text-noite/70' => ! isset($paid[$entry->id])])>{{ isset($paid[$entry->id]) ? '+'.$paid[$entry->id].' SenaCoins' : 'sem SenaCoins ainda' }}</span>
                                <button type="button" class="btn-quiet text-sm text-azul" wire:click="openStudent({{ $entry->id }})">Ver respostas<span class="sr-only"> de {{ $entry->name }}</span></button>
                            @else
                                <span class="text-sm text-noite/75">Não respondeu</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
                <div class="mt-4">{{ $students->links('components.ui.pagination') }}</div>
            @endif
        </x-ui.card>
    @else
        <div class="grid grid-cols-1 gap-5">
            @if ($answeredCount === 0)
                <div class="card">
                    <x-ui.empty title="Ninguém respondeu ainda" sprite="clipboard">
                        @if ($form->isDraft())
                            Publique o formulário para a turma começar a responder.
                        @else
                            As respostas aparecem aqui assim que os alunos enviarem.
                        @endif
                    </x-ui.empty>
                </div>
            @endif

            @foreach ($questions as $index => $item)
                @php($tally = $summary[$index])
                <section class="card min-w-0" wire:key="summary-{{ $index }}">
                    <p class="text-sm font-semibold text-azul">Pergunta {{ $loop->iteration }} de {{ $loop->count }} <span class="font-medium text-noite/75">· {{ $item['type']->label() }}</span></p>
                    <h2 class="mt-1 whitespace-pre-line wrap-anywhere font-marca text-lg font-semibold">{{ $item['prompt'] }}</h2>
                    <p class="mt-1 text-sm">{{ $tally['answered'] }} {{ $tally['answered'] === 1 ? 'resposta' : 'respostas' }}</p>

                    @if ($item['type']->hasOptions())
                        <ul class="mt-3 grid gap-3">
                            @foreach ($item['options'] as $optionIndex => $option)
                                @php($count = $tally['counts'][$optionIndex] ?? 0)
                                <li class="form-tally" wire:key="summary-{{ $index }}-{{ $optionIndex }}">
                                    <span class="min-w-0 wrap-anywhere font-medium">{{ $option }}</span>
                                    <span class="text-sm font-semibold">{{ $count }} · {{ $tally['answered'] > 0 ? round($count * 100 / $tally['answered']) : 0 }}%</span>
                                    <progress value="{{ $count }}" max="{{ max(1, $tally['answered']) }}" aria-label="{{ $count }} de {{ $tally['answered'] }} marcaram {{ $option }}"></progress>
                                </li>
                            @endforeach
                        </ul>
                        @if ($item['type'] === FormQuestionType::Multiple)
                            <p class="mt-2 text-sm text-noite/75">Cada aluno pode marcar mais de uma, então as porcentagens passam de 100% somadas.</p>
                        @endif
                    @elseif ($tally['answered'] > 0)
                        <ul class="mt-3 grid gap-3">
                            @foreach ($tally['samples'] as $sampleIndex => $sample)
                                <li class="min-w-0" wire:key="summary-{{ $index }}-sample-{{ $sampleIndex }}">
                                    <p class="flex flex-wrap items-center gap-2 text-sm font-semibold">
                                        <span class="min-w-0 wrap-anywhere">{{ $sample['name'] }}</span>
                                        @if ($sample['flagged'])
                                            <span class="badge form-flag">Possível colagem</span>
                                        @endif
                                    </p>
                                    @if ($sample['file'])
                                        <x-form-file class="mt-1" :response="$sample['file']" :index="$index" />
                                    @else
                                        <p class="form-answer-text mt-1">{{ $sample['text'] }}</p>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                        <div class="mt-3">
                            <x-ui.button variant="secondary" wire:click="openQuestion({{ $index }})">{{ $item['type']->isText() ? 'Ler todas as respostas' : 'Ver todos os arquivos' }} ({{ $tally['answered'] }})</x-ui.button>
                        </div>
                    @endif
                </section>
            @endforeach
        </div>
    @endif
</x-classroom-theme>
