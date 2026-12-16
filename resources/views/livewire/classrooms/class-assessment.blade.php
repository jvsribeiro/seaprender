@use('App\Enums\AptitudeLevel')

<x-classroom-theme :theme="$classroom->theme()" class="classroom-surface">
    <x-ui.page-header title="Avaliar a turma" subtitle="Uma aula prática ou um projeto, com todos os alunos na mesma tabela." :breadcrumbs="[$classroom->name => route('classrooms.show', [$classroom, 'aba' => 'trilha'])]" />

    {{-- What the teacher already wrote stays on the screen, even when the class closes in another tab. --}}
    @if (! $isWriting && $aptitudes->isEmpty())
        <x-ui.card>
            <x-ui.empty title="Escolha primeiro as aptidões" sprite="trail">A lista fica na aba Trilha da turma.</x-ui.empty>
            <div class="text-center"><x-ui.button :href="route('classrooms.show', [$classroom, 'aba' => 'trilha'])">Escolher aptidões</x-ui.button></div>
        </x-ui.card>
    @elseif (! $isWriting && ! $classroom->isActive())
        <x-ui.card><p>Turma encerrada: reabra para fazer novas avaliações.</p></x-ui.card>
    @elseif (! $isWriting && $students->isEmpty())
        <x-ui.card><x-ui.empty title="Nenhum aluno para avaliar" sprite="users">{{ $delivered > 0 ? 'Todos os alunos já receberam o relatório final.' : 'Os alunos aparecem aqui quando entram na turma.' }}</x-ui.empty></x-ui.card>
    @else
        <form wire:submit="save" class="grid min-w-0 grid-cols-1 gap-5">
            <x-ui.card title="O que você vai avaliar">
                <div class="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-[minmax(0,1fr)_12rem]">
                    <x-ui.input name="title" label="Aula ou atividade" maxlength="160" placeholder="Projeto do cardápio em HTML" autocomplete="off" />
                    <x-ui.input name="assessedOn" label="Data" type="date" :max="today()->toDateString()" />
                </div>
                <fieldset class="mt-4">
                    <legend class="text-sm font-semibold">Que aptidões dava para observar?</legend>
                    <div class="level-options mt-2">
                        @foreach ($aptitudes as $aptitude)
                            <label class="option text-sm" wire:key="choose-{{ $aptitude->id }}" @if ($aptitude->description) title="{{ $aptitude->description }}" @endif>
                                <input type="checkbox" class="size-4 shrink-0 accent-azul" value="{{ $aptitude->id }}" wire:model.live="chosen">
                                <span class="min-w-0">{{ $aptitude->name }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('chosen') <p class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p> @enderror
                </fieldset>
            </x-ui.card>

            @if ($columns->isNotEmpty())
                <x-ui.card title="Nível de cada aluno">
                    <p class="mt-1 text-sm text-noite/80">Marque só quem você observou: aluno em branco não é avaliado. Cada aluno recebe um aviso e vê o próprio comentário.</p>
                    <x-trail.scale class="mt-3" />

                    <div class="relative mt-4 overflow-x-auto" role="region" aria-label="Avaliação de cada aluno" tabindex="0">
                        <table class="trail-table trail-table-form">
                            <thead>
                                <tr>
                                    <th scope="col">Aluno</th>
                                    @foreach ($columns as $aptitude)
                                        <th scope="col" wire:key="column-{{ $aptitude->id }}">
                                            <span class="block">{{ $aptitude->name }}</span>
                                            <select class="field-input mt-1 font-medium" aria-label="Marcar {{ $aptitude->name }} para todos que estão em branco" x-data x-on:change="if ($el.value) { $wire.fillColumn({{ $aptitude->id }}, Number($el.value)); $el.value = '' }">
                                                <option value="">Marcar todos…</option>
                                                @foreach (AptitudeLevel::cases() as $level)
                                                    <option value="{{ $level->value }}">{{ $level->value }} · {{ $level->label() }}</option>
                                                @endforeach
                                            </select>
                                        </th>
                                    @endforeach
                                    <th scope="col">Comentário (opcional)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($students as $student)
                                    <tr wire:key="assess-{{ $student->id }}">
                                        <th scope="row">{{ $student->name }}</th>
                                        @foreach ($columns as $aptitude)
                                            @php($previous = $latest[$student->id][$aptitude->id] ?? null)
                                            <td wire:key="assess-{{ $student->id }}-{{ $aptitude->id }}">
                                                <select class="field-input" aria-label="{{ $aptitude->name }} de {{ $student->name }}" wire:model="levels.{{ $student->id }}.{{ $aptitude->id }}">
                                                    <option value="">Não observei</option>
                                                    @foreach (AptitudeLevel::cases() as $level)
                                                        <option value="{{ $level->value }}">{{ $level->value }} · {{ $level->label() }}</option>
                                                    @endforeach
                                                </select>
                                                <span class="mt-1 block text-xs text-noite/80">{{ $previous ? 'Na última vez: '.$previous->value : 'Primeira vez' }}</span>
                                            </td>
                                        @endforeach
                                        <td>
                                            <textarea rows="2" maxlength="2000" class="field-input" aria-label="Comentário para {{ $student->name }}" wire:model="comments.{{ $student->id }}"></textarea>
                                            @error("comments.{$student->id}") <p class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p> @enderror
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($delivered > 0)
                        <p class="mt-3 text-sm text-noite/80">{{ $delivered === 1 ? '1 aluno já recebeu o relatório final e não aparece' : "{$delivered} alunos já receberam o relatório final e não aparecem" }} na lista.</p>
                    @endif
                </x-ui.card>
            @endif

            @error('levels') <p class="alert" role="alert">{{ $message }}</p> @enderror

            <div class="flex flex-wrap items-center gap-3">
                <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">Salvar avaliações</x-ui.button>
                <x-ui.button variant="secondary" :href="route('classrooms.show', [$classroom, 'aba' => 'trilha'])">Cancelar</x-ui.button>
            </div>
        </form>
    @endif
</x-classroom-theme>
