<div class="grid min-w-0 grid-cols-1 gap-5">
    <x-ui.card title="Acessos da turma">
        <p class="mt-1 text-sm text-noite/80">Quem está com a plataforma aberta, quando cada aluno entrou pela última vez e o que a turma andou fazendo.</p>

        <dl class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
            <div class="min-w-0 border-2 border-noite/10 bg-creme/50 p-3">
                <dt class="text-sm font-semibold">Online agora</dt>
                <dd class="font-marca text-2xl font-bold text-azul">{{ $online->count() }} <span class="text-sm font-semibold">de {{ $roster->count() }}</span></dd>
            </div>
            <div class="min-w-0 border-2 border-noite/10 bg-creme/50 p-3">
                <dt class="text-sm font-semibold">Entraram hoje</dt>
                <dd class="font-marca text-2xl font-bold text-azul">{{ $seenToday }}</dd>
            </div>
            <div class="min-w-0 border-2 border-noite/10 bg-creme/50 p-3">
                <dt class="text-sm font-semibold">Ainda sem nenhum acesso</dt>
                <dd @class(['font-marca text-2xl font-bold', 'text-erro' => $neverSeen > 0, 'text-azul' => $neverSeen === 0])>{{ $neverSeen }}</dd>
            </div>
        </dl>

        <h3 class="mt-4 font-semibold">Quem está online agora</h3>
        @if ($online->isEmpty())
            <p class="text-sm text-noite/80">Ninguém da turma usou a plataforma nos últimos {{ $onlineMinutes }} minutos.</p>
        @else
            <p class="text-sm text-noite/80">Alunos que usaram a plataforma nos últimos {{ $onlineMinutes }} minutos.</p>
            <ul class="mt-2 flex flex-wrap gap-2" aria-label="Alunos online agora">
                @foreach ($online as $student)
                    <li class="badge flex items-center gap-2" wire:key="online-{{ $student->id }}">
                        <span class="size-2 shrink-0 bg-laranja" aria-hidden="true"></span>
                        {{ $student->name }}
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.card>

    <x-ui.card>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-marca text-xl font-semibold text-azul">Último acesso de cada aluno</h2>
            <label class="flex items-center gap-2 text-sm font-medium">
                <input type="checkbox" class="size-4 accent-azul" wire:model.live="onlyMissing">
                Só quem não viu nada
            </label>
        </div>
        <p class="mt-1 text-sm text-noite/80">O último acesso vale para a plataforma inteira. Mural e quizzes contam só esta turma.</p>

        @if ($students->isEmpty())
            <x-ui.empty :title="$onlyMissing ? 'Todo mundo viu alguma coisa' : 'Ninguém matriculado ainda'" sprite="coin" />
        @else
            <div class="mt-3 relative overflow-x-auto" role="region" aria-label="Acessos por aluno" tabindex="0">
                <table class="w-full min-w-[34rem] text-left text-sm">
                    <thead>
                        <tr class="border-b-2 border-noite">
                            <th scope="col" class="py-2 pr-3 font-semibold">Aluno</th>
                            <th scope="col" class="py-2 pr-3 font-semibold">Último acesso</th>
                            <th scope="col" class="py-2 pr-3 font-semibold">Mural</th>
                            <th scope="col" class="py-2 font-semibold">Quizzes</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y-2 divide-noite/10">
                        @foreach ($students as $student)
                            <tr wire:key="student-{{ $student->id }}">
                                <th scope="row" class="py-2 pr-3 font-semibold">{{ $student->name }}</th>
                                <td class="py-2 pr-3">
                                    @if ($student->last_seen_at)
                                        <span title="{{ $student->last_seen_at->format('d/m/Y H:i') }}">{{ $student->last_seen_at->diffForHumans() }}</span>
                                        <span class="block text-xs text-noite/75">{{ $student->last_seen_at->format('d/m/Y · H:i') }}</span>
                                    @else
                                        <span class="font-semibold text-erro">Nunca acessou</span>
                                    @endif
                                </td>
                                <td class="py-2 pr-3">{{ $student->seen_posts_count }} de {{ $postsCount }}</td>
                                <td class="py-2">{{ $student->answered_quizzes_count }} de {{ $quizzesCount }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-3">{{ $students->links('components.ui.pagination') }}</div>
        @endif
    </x-ui.card>

    <x-ui.card title="O que fizeram">
        <p class="mt-1 text-sm text-noite/80">Entradas na plataforma e ações dos alunos nesta turma, da mais recente para a mais antiga.</p>

        <div class="mt-3 flex flex-wrap items-end justify-between gap-3">
            <div class="w-full sm:w-64">
                <label for="access-student" class="mb-1 block text-sm font-semibold">Aluno</label>
                <select id="access-student" class="field-input" wire:model.live="studentId">
                    <option value="">Todos os alunos</option>
                    @foreach ($roster as $student)
                        <option value="{{ $student->id }}" wire:key="access-student-{{ $student->id }}">{{ $student->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex flex-wrap gap-2" role="group" aria-label="Período">
                @foreach ($periods as $key => $label)
                    <button type="button" class="chip" wire:click="$set('period', '{{ $key }}')" aria-pressed="{{ $activePeriod === $key ? 'true' : 'false' }}" wire:key="access-period-{{ $key }}">{{ $label }}</button>
                @endforeach
            </div>
        </div>

        @if ($logs->isEmpty())
            <x-ui.empty title="Nada registrado neste período">Escolha um período maior ou outro aluno para ver mais atividades.</x-ui.empty>
        @else
            @include('livewire.classrooms.progress.timeline', ['logs' => $logs, 'keyPrefix' => 'access-log'])
            <div class="mt-4">{{ $logs->links('components.ui.pagination') }}</div>
        @endif
    </x-ui.card>
</div>
