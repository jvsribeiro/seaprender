<div>
    <x-ui.page-header title="Participação" subtitle="Quem participa mais e quem participa menos nas turmas em andamento." />

    <div class="mb-5 flex flex-wrap items-end gap-4">
        <div class="w-full max-w-xs">
            <label for="turma" class="mb-1 block text-sm font-semibold">Turma</label>
            <select id="turma" class="field-input" wire:model.live="classroomId">
                <option value="">Todas as turmas em andamento</option>
                @foreach ($classrooms as $classroom)
                    <option value="{{ $classroom->id }}" wire:key="turma-{{ $classroom->id }}">{{ $classroom->name }}</option>
                @endforeach
            </select>
        </div>
        @if ($areas->isNotEmpty())
            <div class="w-full max-w-xs">
                <label for="area" class="mb-1 block text-sm font-semibold">Área do professor</label>
                <select id="area" class="field-input" wire:model.live="area">
                    <option value="">Todas as áreas</option>
                    @foreach ($areas as $option)
                        <option value="{{ $option }}" wire:key="area-{{ $loop->index }}">{{ $option }}</option>
                    @endforeach
                </select>
            </div>
        @endif
    </div>

    <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-ui.stat label="Alunos nas turmas" :value="$studentsCount" sprite="users" />
        <x-ui.stat label="Participação média" :value="$averageRate === null ? '—' : $averageRate.'%'" sprite="chart" />
        <x-ui.stat :label="'Sem acessar há '.$awayDays.' dias ou mais'" :value="$awayCount" sprite="eye" />
        <x-ui.stat label="Não fizeram nenhuma atividade" :value="$idleCount" sprite="clipboard" />
    </div>

    <p class="card mb-6 py-3 text-sm">A participação é a parte das atividades publicadas na turma (quizzes, formulários e posts do mural que contam como atividade) que o aluno já fez, igual à aba Progresso da turma. No empate, fica na frente quem fez mais atividades e depois quem ganhou mais SenaCoins. Quem nunca entrou também conta como sem acessar.</p>

    @if ($most->isEmpty())
        <div class="card mb-6">
            <x-ui.empty title="Ainda não há o que comparar" sprite="users">As listas aparecem quando as turmas tiverem alunos e atividades publicadas.</x-ui.empty>
        </div>
    @else
        <div class="mb-6 grid grid-cols-1 gap-5 lg:grid-cols-2">
            @foreach (['Participam mais' => $most, 'Participam menos' => $least] as $title => $rows)
                <x-ui.card :title="$title" wire:key="lista-{{ $loop->index }}">
                    @if ($rows->isEmpty())
                        <p class="mt-2 text-sm">Só há um aluno com atividades para comparar.</p>
                    @else
                        <ol class="mt-2 divide-y-2 divide-noite/10">
                            @foreach ($rows as $row)
                                <li class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2.5" wire:key="lista-{{ $loop->parent->index }}-{{ $row['classroom']->id }}-{{ $row['student']->id }}">
                                    <x-ui.avatar :name="$row['student']->name" />
                                    <div class="min-w-0 flex-1 basis-40">
                                        <a class="font-semibold text-azul underline underline-offset-2 wrap-anywhere" href="{{ route('admin.users.show', $row['student']) }}" wire:navigate>{{ $row['student']->name }}</a>
                                        <p class="text-sm text-noite/75 wrap-anywhere">{{ $row['classroom']->name }}</p>
                                        <x-classroom-progress-meter :name="$row['student']->name" :completed="$row['done']" :total="$row['total']" />
                                    </div>
                                    <div class="text-right text-sm">
                                        <p class="font-marca text-2xl font-bold tabular-nums text-azul">{{ $row['rate'] }}%</p>
                                        <p>{{ $row['coins'] === 1 ? '1 SenaCoin' : $row['coins'].' SenaCoins' }}</p>
                                        <p @class(['text-noite/75' => $row['student']->last_seen_at, 'font-semibold text-erro' => ! $row['student']->last_seen_at])>{{ $row['student']->last_seen_at ? 'Acessou '.$row['student']->last_seen_at->diffForHumans() : 'Nunca acessou' }}</p>
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </x-ui.card>
            @endforeach
        </div>
    @endif

    <x-ui.card title="Por turma">
        @if ($summaries->isEmpty())
            <x-ui.empty title="Nenhuma turma em andamento neste filtro" sprite="book" />
        @else
            <div class="mt-3 relative overflow-x-auto" role="region" aria-label="Participação por turma" tabindex="0">
                <table class="w-full min-w-[44rem] text-left text-sm">
                    <thead>
                        <tr class="border-b-2 border-noite">
                            <th scope="col" class="py-2 pr-3 font-semibold">Turma</th>
                            <th scope="col" class="py-2 pr-3 font-semibold">Professor e área</th>
                            <th scope="col" class="py-2 pr-3 font-semibold">Alunos</th>
                            <th scope="col" class="py-2 pr-3 font-semibold">Atividades</th>
                            <th scope="col" class="py-2 pr-3 font-semibold">Participação média</th>
                            <th scope="col" class="py-2 font-semibold">Sem acessar há {{ $awayDays }} dias</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y-2 divide-noite/10">
                        @foreach ($summaries as $summary)
                            @php($classroom = $summary['classroom'])
                            <tr wire:key="resumo-{{ $classroom->id }}">
                                <th scope="row" class="py-2 pr-3 font-semibold">
                                    <a class="text-azul underline underline-offset-2" href="{{ route('classrooms.show', [$classroom, 'aba' => 'progresso']) }}" wire:navigate>{{ $classroom->name }}</a>
                                </th>
                                <td class="py-2 pr-3">
                                    {{ $classroom->teacher->name }}
                                    <span class="block text-xs text-noite/75">{{ $classroom->teacher->teaching_area ?? 'Área não informada' }}</span>
                                </td>
                                <td class="py-2 pr-3 tabular-nums">{{ $summary['students'] }}</td>
                                <td class="py-2 pr-3 tabular-nums">{{ $summary['activities'] }}</td>
                                <td class="py-2 pr-3 font-semibold tabular-nums">{{ $summary['rate'] === null ? '—' : $summary['rate'].'%' }}</td>
                                <td class="py-2 tabular-nums">{{ $summary['away'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.card>
</div>
