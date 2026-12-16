<div class="grid min-w-0 grid-cols-1 gap-5">
    @if ($canManage && $selected)
        <div>
            <x-ui.button variant="secondary" wire:click="closeStudent">Voltar para a lista de alunos</x-ui.button>
        </div>
        <livewire:classrooms.student-activity :classroom="$classroom" :student-id="$selected" :key="'student-activity-'.$selected" />
    @elseif ($canManage)
        <x-ui.card title="Acompanhamento da turma">
            <p class="mt-1 text-sm text-noite/80">Veja quem já fez as atividades desta turma: quizzes, formulários e os posts do mural que contam como atividade. Em "Ver desempenho" você confere, aluno por aluno, o que está feito, o que falta e de onde vieram os SenaCoins.</p>
        </x-ui.card>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ([
                'atividades' => ['Atividades publicadas', $total, 'clipboard'],
                'media' => ['Conclusão média da turma', $summary['average'].'%', 'check'],
                'pendencias' => ['Alunos com pendências', $summary['pending'], 'scroll'],
                'sem-acesso' => ['Alunos que nunca abriram a turma', $summary['unopened'], 'eye'],
            ] as $metric => [$label, $value, $sprite])
                <div class="card flex min-w-0 items-center gap-4 py-4" wire:key="progress-summary-{{ $metric }}">
                    <x-pixel :name="$sprite" :palette="['w' => 'currentColor']" class="w-10 shrink-0 text-azul" />
                    <div class="min-w-0">
                        <p class="font-marca text-4xl font-bold leading-none tabular-nums text-azul">{{ $value }}</p>
                        <p class="mt-1 text-sm font-medium">{{ $label }}</p>
                    </div>
                </div>
            @endforeach
        </div>

        <x-ui.card title="Alunos">
            @if ($summary['students'] === 0)
                <x-ui.empty title="Sem alunos matriculados" sprite="coin">O progresso aparece quando houver alunos na turma.</x-ui.empty>
            @else
                <div class="mt-3 flex flex-wrap items-end justify-between gap-3">
                    <div class="flex flex-wrap gap-2" role="group" aria-label="Filtrar alunos pela situação">
                        @foreach ($filters as $key => $label)
                            <button type="button" class="chip" wire:click="$set('filter', '{{ $key }}')" aria-pressed="{{ $activeFilter === $key ? 'true' : 'false' }}" wire:key="progress-filter-{{ $key }}">{{ $label }}</button>
                        @endforeach
                    </div>
                    <div class="w-full sm:w-64">
                        <label for="progress-search" class="mb-1 block text-sm font-semibold">Buscar aluno pelo nome</label>
                        <input id="progress-search" type="search" class="field-input" wire:model.live.debounce.300ms="search" placeholder="Digite um nome" autocomplete="off">
                    </div>
                </div>

                @if ($rows->isEmpty())
                    <x-ui.empty title="Nenhum aluno nesta seleção">Troque o filtro ou apague a busca para ver a turma inteira.</x-ui.empty>
                @else
                    <div class="mt-4 relative overflow-x-auto" role="region" aria-label="Progresso por aluno" tabindex="0">
                        <table class="w-full min-w-[38rem] text-left text-sm">
                            <thead class="border-b-2 border-noite/15 text-azul">
                                <tr>
                                    <th class="px-2 py-3" scope="col">Aluno</th>
                                    <th class="px-2 py-3" scope="col">Último acesso</th>
                                    <th class="px-2 py-3" scope="col">Atividades feitas</th>
                                    <th class="px-2 py-3" scope="col">Situação</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-noite/10">
                                @foreach ($rows as $row)
                                    <tr wire:key="student-progress-{{ $row['id'] }}">
                                        <th class="min-w-40 px-2 py-3 font-semibold" scope="row">
                                            <span class="wrap-anywhere">{{ $row['name'] }}</span>
                                            <div>
                                                <button id="aluno-{{ $row['id'] }}" type="button" class="btn-quiet text-sm text-azul" wire:click="showStudent({{ $row['id'] }})">Ver desempenho<span class="sr-only"> de {{ $row['name'] }}</span></button>
                                            </div>
                                        </th>
                                        <td class="px-2 py-3">
                                            @if ($row['last_seen_at'])
                                                <span title="{{ $row['last_seen_at']->format('d/m/Y H:i') }}">{{ $row['last_seen_at']->diffForHumans() }}</span>
                                                <span class="block text-xs text-noite/75">{{ $row['last_seen_at']->format('d/m/Y · H:i') }}</span>
                                                @unless ($row['opened'])
                                                    <span class="block text-xs font-semibold text-erro">Ainda não abriu esta turma</span>
                                                @endunless
                                            @else
                                                <span class="font-semibold text-erro">Nunca acessou</span>
                                            @endif
                                        </td>
                                        <td class="px-2 py-3">
                                            <x-classroom-progress-meter :name="$row['name']" :completed="$row['done']" :total="$total" class="min-w-36" />
                                        </td>
                                        <td class="px-2 py-3">
                                            @switch($row['status'])
                                                @case('done')
                                                    <x-ui.badge>Em dia</x-ui.badge>
                                                    @break
                                                @case('pending')
                                                    <span class="badge bg-pessego text-noite">Com pendências</span>
                                                    @break
                                                @case('idle')
                                                    <x-ui.badge tone="muted">Ainda não começou</x-ui.badge>
                                                    @break
                                                @default
                                                    <span class="text-noite/75">Sem atividades</span>
                                            @endswitch
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-4">{{ $rows->links('components.ui.pagination') }}</div>
                @endif
            @endif
        </x-ui.card>
    @else
        @php
            $doneCount = $checklist['done']->count();
        @endphp

        <x-ui.card title="Meu progresso">
            <p class="mt-1 text-sm text-noite/80">Aqui você vê o que já fez nesta turma e o que ainda falta. Só você e quem dá a aula enxergam estas informações.</p>

            <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
                <div class="min-w-0 border-2 border-noite/10 bg-creme/50 p-3">
                    <x-pixel name="check" :palette="['w' => 'currentColor']" class="w-8 text-azul" />
                    <p class="mt-2 text-sm font-semibold">Atividades feitas</p>
                    <p class="font-marca text-2xl font-bold text-azul">{{ $doneCount }} <span class="text-sm font-semibold">de {{ $checklist['total'] }}</span></p>
                    <progress class="h-2 w-full accent-azul" value="{{ $doneCount }}" max="{{ max(1, $checklist['total']) }}" aria-label="Minhas atividades feitas"></progress>
                </div>
                <div class="min-w-0 border-2 border-noite/10 bg-creme/50 p-3">
                    <x-pixel name="book" :palette="['w' => 'currentColor']" class="w-8 text-azul" />
                    <p class="mt-2 text-sm font-semibold">Publicações do mural abertas</p>
                    <p class="font-marca text-2xl font-bold text-azul">{{ min($muralSeen, $muralTotal) }} <span class="text-sm font-semibold">de {{ $muralTotal }}</span></p>
                    <progress class="h-2 w-full accent-azul" value="{{ min($muralSeen, $muralTotal) }}" max="{{ max(1, $muralTotal) }}" aria-label="Publicações do mural que abri"></progress>
                </div>
                <div class="min-w-0 border-2 border-noite/10 bg-creme/50 p-3">
                    <x-pixel name="coin" class="w-8" />
                    <p class="mt-2 text-sm font-semibold">Meus SenaCoins na lojinha</p>
                    <p class="font-marca text-2xl font-bold text-azul">{{ $balance }} <span class="text-sm font-semibold">SenaCoins</span></p>
                </div>
            </div>
        </x-ui.card>

        <x-ui.card title="O que falta fazer">
            @if ($checklist['total'] === 0)
                <x-ui.empty title="Nenhuma atividade por enquanto">Quando a turma tiver um quiz, um formulário ou outra atividade no mural, a lista aparece aqui.</x-ui.empty>
            @elseif ($checklist['pending']->isEmpty() && $checklist['missed']->isNotEmpty())
                <p class="mt-1 text-sm text-noite/80">Nenhuma atividade aberta espera por você agora.</p>
            @elseif ($checklist['pending']->isEmpty())
                <x-ui.empty title="Tudo em dia!" sprite="trophy">Você já fez todas as atividades desta turma.</x-ui.empty>
            @else
                <p class="mt-1 text-sm text-noite/80">Toque no botão de cada atividade para ir direto até ela.</p>
                <ul class="mt-3 divide-y-2 divide-noite/10">
                    @foreach ($checklist['pending'] as $activity)
                        <li class="flex flex-wrap items-center justify-between gap-3 py-3" wire:key="pending-{{ $activity['key'] }}">
                            <div class="min-w-0 flex-1 basis-56">
                                <x-ui.badge tone="muted">{{ $activity['kindLabel'] }}</x-ui.badge>
                                <p class="mt-1 wrap-anywhere font-semibold">{{ $activity['title'] }}</p>
                                @if ($activity['due_on'])
                                    <p class="text-sm text-noite/80">Entrega até {{ $activity['due_on']->format('d/m/Y') }}</p>
                                @endif
                            </div>
                            <a href="{{ $activity['url'] }}" class="btn-px btn-sm">{{ $activity['action'] }}<span class="sr-only">: {{ $activity['title'] }}</span></a>
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($checklist['missed']->isNotEmpty())
                <div class="mt-4 border-t-2 border-noite/10 pt-3">
                    <h3 class="font-semibold">Encerradas sem a sua resposta</h3>
                    <p class="text-sm text-noite/80">Estas atividades já foram fechadas e não recebem mais respostas.</p>
                    <ul class="mt-2 grid gap-1 text-sm">
                        @foreach ($checklist['missed'] as $activity)
                            <li class="wrap-anywhere" wire:key="missed-{{ $activity['key'] }}"><span class="font-semibold">{{ $activity['kindLabel'] }}:</span> {{ $activity['title'] }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </x-ui.card>

        <x-ui.card title="Já feito">
            @if ($checklist['done']->isEmpty())
                <x-ui.empty title="Sua lista começa aqui" sprite="star">Cada atividade que você concluir aparece nesta lista com a data.</x-ui.empty>
            @else
                <ul class="mt-2 divide-y-2 divide-noite/10">
                    @foreach ($checklist['done'] as $activity)
                        <li class="flex flex-wrap items-center justify-between gap-3 py-3" wire:key="done-{{ $activity['key'] }}">
                            <div class="min-w-0 flex-1 basis-56">
                                <x-ui.badge tone="muted">{{ $activity['kindLabel'] }}</x-ui.badge>
                                <p class="mt-1 wrap-anywhere font-semibold">{{ $activity['title'] }}</p>
                                <p class="text-sm">
                                    @if ($activity['at'])
                                        Feito em <time datetime="{{ $activity['at']->toIso8601String() }}">{{ $activity['at']->format('d/m/Y') }}</time>
                                    @else
                                        Feito
                                    @endif
                                    @if ($activity['detail'])
                                        <span aria-hidden="true">·</span> {{ $activity['detail'] }}
                                    @endif
                                </p>
                            </div>
                            <a href="{{ $activity['url'] }}" class="btn-quiet text-sm text-azul">Rever<span class="sr-only">: {{ $activity['title'] }}</span></a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.card>

        <x-ui.card title="Meus resumos">
            @forelse ($notes as $note)
                <article class="mt-3 border-t border-noite/10 pt-3" wire:key="summary-{{ $note->id }}">
                    <h3 class="wrap-anywhere font-semibold text-azul">{{ $note->title }}</h3>
                    <p class="mt-1 whitespace-pre-wrap wrap-anywhere text-sm">{{ $note->summary }}</p>
                </article>
            @empty
                <x-ui.empty title="Seu caderno começa aqui">Os resumos que você enviar nas reflexões do mural ficam guardados nesta aba.</x-ui.empty>
            @endforelse
            {{ $notes->links('components.ui.pagination') }}
        </x-ui.card>

        @if ($games->isNotEmpty())
            <x-ui.card title="Partidas ao vivo recentes">
                <ul class="mt-2 divide-y divide-noite/10">
                    @foreach ($games as $game)
                        <li class="flex flex-wrap items-center justify-between gap-3 py-3" wire:key="personal-game-{{ $game->id }}">
                            <div class="min-w-0">
                                <p class="wrap-anywhere font-semibold text-azul">{{ $game->title }}</p>
                                <p class="text-sm">{{ $game->points }} pontos na partida</p>
                            </div>
                            <x-ui.button variant="secondary" :href="route('quizzes.live', $game->id)">Ver resultado</x-ui.button>
                        </li>
                    @endforeach
                </ul>
            </x-ui.card>
        @endif
    @endif
</div>
