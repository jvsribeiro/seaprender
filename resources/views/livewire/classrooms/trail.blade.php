@use('App\Support\AptitudeTrail')

<div class="grid min-w-0 grid-cols-1 gap-5">
    @if ($selected !== null)
        @if ($canOversee)
            <div>
                <x-ui.button variant="secondary" wire:click="closeStudent">Voltar para o mapa da turma</x-ui.button>
            </div>
        @endif
        <livewire:classrooms.student-trail :classroom="$classroom" :student-id="$selected" :key="'student-trail-'.$selected" />
    @elseif ($aptitudes->isEmpty() || $editingAptitudes)
        @if ($canManage && $classroom->isActive())
            <livewire:classrooms.aptitude-editor :classroom="$classroom" :key="'aptitude-editor-'.$classroom->id" />
        @else
            <x-ui.card title="Trilha de aptidões">
                <x-ui.empty title="A turma ainda não tem aptidões" sprite="trail">
                    {{ $canManage ? 'Reabra a turma para escolher o que observar nos alunos.' : 'O professor escolhe o que observar e a trilha de cada aluno começa na primeira avaliação.' }}
                </x-ui.empty>
            </x-ui.card>
        @endif
    @else
        <x-ui.card>
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-0 flex-1 basis-72">
                    <h2 class="font-marca text-xl font-semibold text-azul">Trilha de aptidões</h2>
                    <p class="mt-1 text-sm text-noite/80">Cada aluno tem a sua trilha: {{ $canManage ? 'você' : 'o professor' }} avalia e comenta durante o curso, e o mapa, o gráfico e o relatório se montam com isso. Toque no nome para abrir a trilha do aluno.</p>
                </div>
                @if ($canManage && $classroom->isActive())
                    <div class="flex flex-wrap gap-3">
                        <x-ui.button :href="route('classrooms.trail.assess', $classroom)">Avaliar a turma</x-ui.button>
                        <x-ui.button id="mudar-aptidoes" variant="secondary" wire:click="editAptitudes">Mudar aptidões</x-ui.button>
                    </div>
                @endif
            </div>
        </x-ui.card>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <x-ui.stat label="Alunos com avaliação" :value="$summary['assessed'].' de '.$summary['students']" sprite="user-check" />
            <x-ui.stat label="Aptidões observadas" :value="$aptitudes->count()" sprite="trail" />
            <x-ui.stat :label="'Sem avaliação nos últimos '.AptitudeTrail::STALE_DAYS.' dias'" :value="$summary['due']" sprite="clipboard" />
            <x-ui.stat label="Relatórios finais entregues" :value="$summary['delivered'].' de '.$summary['students']" sprite="trophy" />
        </div>

        <x-ui.card title="Mapa da turma">
            @if ($summary['students'] === 0)
                <x-ui.empty title="Sem alunos matriculados" sprite="users">A trilha de cada aluno aparece quando ele entra na turma.</x-ui.empty>
            @else
                <p class="mt-1 text-sm text-noite/80">O nível mais recente de cada aluno. Abra a trilha para ler os comentários e ver a evolução.</p>
                <div class="mt-3 flex flex-wrap items-end justify-between gap-3">
                    <div class="flex flex-wrap gap-2" role="group" aria-label="Filtrar alunos pela trilha">
                        @foreach ($filters as $key => $label)
                            <button type="button" class="chip" wire:click="$set('filter', '{{ $key }}')" aria-pressed="{{ $activeFilter === $key ? 'true' : 'false' }}" wire:key="trail-filter-{{ $key }}">{{ $label }}</button>
                        @endforeach
                    </div>
                    <div class="w-full sm:w-64">
                        <label for="trail-search" class="mb-1 block text-sm font-semibold">Buscar aluno pelo nome</label>
                        <input id="trail-search" type="search" class="field-input" wire:model.live.debounce.300ms="search" placeholder="Digite um nome" autocomplete="off">
                    </div>
                </div>

                @if ($rows->isEmpty())
                    <x-ui.empty title="Nenhum aluno nesta seleção">Troque o filtro ou apague a busca para ver a turma inteira.</x-ui.empty>
                @else
                    <div class="relative mt-4 overflow-x-auto" role="region" aria-label="Nível de cada aluno em cada aptidão" tabindex="0">
                        <table class="trail-table">
                            <thead>
                                <tr>
                                    <th scope="col">Aluno</th>
                                    @foreach ($aptitudes as $aptitude)
                                        <th scope="col" class="trail-table-aptitude" wire:key="map-aptitude-{{ $aptitude->id }}">{{ $aptitude->name }}</th>
                                    @endforeach
                                    <th scope="col">Última avaliação</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($rows as $row)
                                    <tr wire:key="map-student-{{ $row['id'] }}">
                                        <th scope="row">
                                            <button id="aluno-{{ $row['id'] }}" type="button" class="btn-quiet text-left text-azul" wire:click="showStudent({{ $row['id'] }})">{{ $row['name'] }}<span class="sr-only">: abrir a trilha</span></button>
                                        </th>
                                        @foreach ($aptitudes as $aptitude)
                                            <td class="text-center" wire:key="map-{{ $row['id'] }}-{{ $aptitude->id }}"><x-trail.cell :level="$row['levels'][$aptitude->id] ?? null" /></td>
                                        @endforeach
                                        <td>
                                            @if ($row['delivered'])
                                                <x-ui.badge>Relatório entregue</x-ui.badge>
                                            @elseif ($row['assessed_on'] === null)
                                                <span class="font-semibold text-erro">Nenhuma ainda</span>
                                            @else
                                                <time datetime="{{ $row['assessed_on']->toDateString() }}">{{ $row['assessed_on']->format('d/m/Y') }}</time>
                                                @if ($row['due'])
                                                    <span class="block text-xs font-semibold text-erro">Há mais de {{ AptitudeTrail::STALE_DAYS }} dias</span>
                                                @endif
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-4">{{ $rows->links('components.ui.pagination') }}</div>
                @endif

                <x-trail.scale class="mt-5 border-t-2 border-noite/10 pt-4" />
            @endif
        </x-ui.card>

        @if ($summary['assessed'] > 0)
            <x-ui.card title="Como a turma está em cada aptidão">
                <p class="mt-1 text-sm text-noite/80">Quantos alunos estão em cada nível hoje. Uma barra com muito azul claro mostra o que vale retomar com todos.</p>
                <ul class="mt-3 flex flex-wrap gap-x-5 gap-y-2 text-sm">
                    @foreach (\App\Enums\AptitudeLevel::cases() as $level)
                        <li class="flex items-center gap-2" wire:key="spread-level-{{ $level->value }}"><x-trail.cell :level="$level" bare /> {{ $level->label() }}</li>
                    @endforeach
                </ul>
                <x-trail.spread class="mt-4" :spread="$spread" />
            </x-ui.card>
        @endif

        <details class="card">
            <summary class="cursor-pointer font-marca text-lg font-semibold text-azul">Em que a trilha se baseia</summary>
            <x-trail.references class="mt-2" />
            <p class="mt-4 text-sm text-noite/80">Sua escola usa as menções Atendido, Parcialmente atendido e Não atendido? Os níveis 3 e 4 equivalem a Atendido, o 2 a Parcialmente atendido e o 1 a Não atendido. Essa leitura é nossa: confira com a coordenação.</p>
        </details>
    @endif
</div>
