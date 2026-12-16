@php
    $isOpen = $review === null;
    $canAssess = $canManage && $isOpen && $classroom->isActive() && $aptitudes->isNotEmpty();
    $latestStep = $assessments->last(fn ($assessment) => filled($assessment->next_step));
    $unread = $isOwn ? $assessments->first(fn ($assessment) => $assessment->acknowledged_at === null) : null;
    $unreadReview = $isOwn && $review && $review->acknowledged_at === null;
@endphp

<div class="grid min-w-0 grid-cols-1 gap-5">
    <x-ui.card>
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex min-w-0 flex-1 basis-72 items-center gap-3">
                <x-ui.avatar :name="$student->name" />
                <div class="min-w-0">
                    <h2 id="trilha-do-aluno" tabindex="-1" class="scroll-mt-20 wrap-anywhere font-marca text-xl font-semibold text-azul">{{ $isOwn ? 'Minha trilha' : $student->name }}</h2>
                    <p class="text-sm text-noite/80">
                        @if ($isOwn)
                            O que o professor observou em você durante a turma e o que vem depois. Só você, o professor e a administração veem.
                        @else
                            Trilha de aptidões em {{ $classroom->curricular_unit }}
                        @endif
                    </p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <x-ui.badge :tone="$isOpen ? 'muted' : 'blue'">{{ $isOpen ? 'Em andamento' : 'Relatório final entregue' }}</x-ui.badge>
                @if ($unreadReview)
                    <a class="btn-px btn-sm" href="#relatorio-final">Ler o relatório final</a>
                @elseif ($unread)
                    <a class="btn-px btn-sm" href="#avaliacao-{{ $unread->id }}">Ler a devolutiva nova</a>
                @endif
                @if ($canAssess && $writing === '')
                    <x-ui.button wire:click="assess">Avaliar</x-ui.button>
                @endif
                @if ($assessments->isNotEmpty())
                    <x-ui.button variant="secondary" :href="route('classrooms.trail.report', [$classroom, $student->id])">Abrir relatório</x-ui.button>
                @endif
                @unless ($isOwn)
                    <a class="btn-quiet text-sm" href="{{ route('classrooms.show', [$classroom, 'aba' => 'progresso', 'aluno' => $student->id]) }}" wire:navigate>Ver desempenho</a>
                @endunless
            </div>
        </div>
        @if ($canManage && $isOpen && ! $classroom->isActive())
            <p class="mt-3 text-sm text-noite/80">Turma encerrada: reabra para fazer novas avaliações. O relatório final pode ser escrito assim mesmo.</p>
        @endif
    </x-ui.card>

    {{-- It stays open when the class or the trail closes in another tab, so nothing the teacher wrote is lost. --}}
    @if ($writing === 'assessment' && $canManage)
        @include('livewire.classrooms.trail.assessment-form')
    @endif

    @if ($assessments->isEmpty())
        <x-ui.card>
            <x-ui.empty :title="$isOwn ? 'Sua trilha começa na primeira avaliação' : 'Esta trilha ainda não começou'" sprite="trail">
                @if ($isOwn)
                    Quando o professor avaliar você, o comentário, o mapa e o próximo passo aparecem aqui.
                @elseif ($aptitudes->isEmpty())
                    {{ $canManage ? 'Escolha primeiro as aptidões da turma no mapa da turma.' : 'O professor ainda não escolheu as aptidões da turma.' }}
                @else
                    A primeira avaliação é o ponto de partida: mostra o que o aluno já traz e serve de comparação até o fim.
                @endif
            </x-ui.empty>
        </x-ui.card>
    @else
        @if ($isOpen && $latestStep)
            <section class="trail-next" aria-labelledby="proximo-passo">
                <x-pixel name="bolt" class="w-8 shrink-0" on-light />
                <div class="min-w-0">
                    <h3 id="proximo-passo" class="font-marca font-semibold text-azul">{{ $isOwn ? 'Seu próximo passo' : 'Próximo passo combinado' }}</h3>
                    <p class="whitespace-pre-line wrap-anywhere">{{ $latestStep->next_step }}</p>
                    <p class="mt-1 text-sm text-noite/80">{{ $latestStep->title }}, {{ $latestStep->assessed_on->format('d/m/Y') }}</p>
                </div>
            </section>
        @endif

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <x-ui.stat label="Aptidões por conta própria (nível 3 ou 4)" :value="$summary['reached'].' de '.$summary['aptitudes']" sprite="star" />
            <x-ui.stat label="Aptidões que subiram desde o início" :value="$summary['improved']" sprite="trail" />
            <x-ui.stat :label="$assessments->count() === 1 ? 'Avaliação, em '.$assessments->last()->assessed_on->format('d/m/Y') : 'Avaliações, a última em '.$assessments->last()->assessed_on->format('d/m/Y')" :value="$assessments->count()" sprite="clipboard" />
        </div>

        <x-ui.card title="Mapa de aptidões">
            <x-trail.legend class="mt-2" />
            <x-trail.charts class="mt-4" :aptitudes="$aptitudes" />
            @if ($summary['seen'] < \App\Support\AptitudeMap::MIN_AXES)
                <p class="mt-3 text-sm text-noite/80">O desenho do mapa aparece com {{ \App\Support\AptitudeMap::MIN_AXES }} aptidões avaliadas ou mais.</p>
            @endif
            <x-trail.scale class="mt-5 border-t-2 border-noite/10 pt-4" />
        </x-ui.card>

        @if ($assessments->count() > 1)
            <x-ui.card title="Evolução">
                <p class="mt-1 text-sm text-noite/80">Cada coluna é uma avaliação, na ordem em que aconteceu.</p>
                <x-trail.evolution class="mt-3" wire:key="evolution-{{ $assessments->count() }}" :aptitudes="$aptitudes" :assessments="$assessments" />
            </x-ui.card>
        @endif
    @endif

    @if ($assessments->isNotEmpty() || $canManage)
        <x-ui.card title="O caminho até aqui">
            <ol id="caminho" tabindex="-1" class="trail-path mt-4">
                @foreach ($assessments as $assessment)
                    <li id="avaliacao-{{ $assessment->id }}" tabindex="-1" class="trail-stop" wire:key="stop-{{ $assessment->id }}">
                        <span class="trail-node" aria-hidden="true">{{ $loop->iteration }}</span>
                        <article class="min-w-0">
                            <h3 class="wrap-anywhere font-marca text-lg font-semibold text-azul">{{ $assessment->title }}</h3>
                            <p class="text-sm text-noite/80"><time datetime="{{ $assessment->assessed_on->toDateString() }}">{{ $assessment->assessed_on->format('d/m/Y') }}</time>@if ($assessment->author) · {{ $assessment->author->name }}@endif</p>

                            <ul class="mt-2 flex flex-wrap gap-x-4 gap-y-2 text-sm">
                                @foreach ($steps[$assessment->id] ?? [] as $step)
                                    <li class="flex items-center gap-2" wire:key="stop-{{ $assessment->id }}-{{ $loop->index }}">
                                        <x-trail.cell :level="$step['level']" />
                                        <span>{{ $step['name'] }}
                                            @if ($step['previous'] && $step['previous'] !== $step['level'])
                                                <span class="font-semibold">{{ $step['previous']->value < $step['level']->value ? 'subiu de' : 'era' }} {{ $step['previous']->value }}</span>
                                            @endif
                                        </span>
                                    </li>
                                @endforeach
                            </ul>

                            @if ($assessment->comment)
                                <p class="mt-3 max-w-prose whitespace-pre-line wrap-anywhere">{{ $assessment->comment }}</p>
                            @endif
                            @if ($assessment->next_step)
                                <p class="mt-2 max-w-prose whitespace-pre-line wrap-anywhere border-l-4 border-laranja pl-3"><span class="font-semibold">Próximo passo:</span> {{ $assessment->next_step }}</p>
                            @endif

                            @error("assessment.{$assessment->id}") <p class="alert mt-3" role="alert">{{ $message }}</p> @enderror

                            <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
                                @if ($assessment->acknowledged_at)
                                    <span class="font-semibold">Lido em {{ $assessment->acknowledged_at->format('d/m/Y') }}</span>
                                @elseif ($isOwn)
                                    <x-ui.button wire:click="acknowledge({{ $assessment->id }}, '{{ $assessment->version() }}')" wire:loading.attr="disabled" wire:target="acknowledge">Li a devolutiva<span class="sr-only"> de {{ $assessment->title }}</span></x-ui.button>
                                @else
                                    <span class="text-noite/80">O aluno ainda não confirmou a leitura</span>
                                @endif
                                @if ($canManage && $isOpen && $classroom->isActive() && $writing === '')
                                    <button type="button" class="btn-quiet text-azul" wire:click="assess({{ $assessment->id }})">Corrigir<span class="sr-only"> {{ $assessment->title }}</span></button>
                                    <x-ui.confirm title="Apagar esta avaliação?" label="Apagar" action="removeAssessment({{ $assessment->id }})">
                                        <x-slot:trigger>
                                            <button type="button" class="btn-quiet text-erro">Apagar<span class="sr-only"> {{ $assessment->title }}</span></button>
                                        </x-slot:trigger>
                                        Os níveis e o comentário de "{{ $assessment->title }}" saem da trilha. Não dá para desfazer.
                                    </x-ui.confirm>
                                @endif
                            </div>
                        </article>
                    </li>
                @endforeach

                <li id="relatorio-final" tabindex="-1" class="trail-stop" wire:key="stop-final">
                    <span @class(['trail-node', 'trail-node-ahead' => $isOpen]) aria-hidden="true"><x-pixel name="trophy" class="w-6" /></span>
                    <article class="min-w-0">
                        <h3 class="font-marca text-lg font-semibold text-azul">Relatório final</h3>
                        @error('review') <p class="alert my-2" role="alert">{{ $message }}</p> @enderror
                        @if ($writing === 'review' && $canManage)
                            @include('livewire.classrooms.trail.review-form')
                        @elseif ($review)
                            <p class="text-sm text-noite/80"><time datetime="{{ $review->created_at->toDateString() }}">{{ $review->created_at->format('d/m/Y') }}</time>@if ($review->author) · {{ $review->author->name }}@endif</p>
                            <p class="mt-3 max-w-prose whitespace-pre-line wrap-anywhere">{{ $review->opinion }}</p>
                            @if ($review->next_step)
                                <p class="mt-2 max-w-prose whitespace-pre-line wrap-anywhere border-l-4 border-laranja pl-3"><span class="font-semibold">Para seguir em frente:</span> {{ $review->next_step }}</p>
                            @endif
                            <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
                                @if ($review->acknowledged_at)
                                    <span class="font-semibold">Lido em {{ $review->acknowledged_at->format('d/m/Y') }}</span>
                                @elseif ($isOwn)
                                    <x-ui.button wire:click="acknowledgeReview('{{ $review->version() }}')" wire:loading.attr="disabled" wire:target="acknowledgeReview">Li o relatório final</x-ui.button>
                                @else
                                    <span class="text-noite/80">O aluno ainda não confirmou a leitura</span>
                                @endif
                                @if ($canManage)
                                    @if ($writing === '')
                                        <button type="button" class="btn-quiet text-azul" wire:click="writeReview">Corrigir o parecer</button>
                                    @endif
                                    <x-ui.confirm title="Reabrir esta trilha?" label="Reabrir" action="reopen">
                                        <x-slot:trigger>
                                            <button type="button" class="btn-quiet text-erro">Reabrir a trilha</button>
                                        </x-slot:trigger>
                                        O parecer final é apagado e o relatório volta a ser parcial. As avaliações continuam como estão.
                                    </x-ui.confirm>
                                @endif
                            </div>
                        @elseif ($canManage && $assessments->isNotEmpty())
                            <p class="text-sm text-noite/80">No fim da turma, escreva o parecer. O relatório junta o mapa, a evolução e os seus comentários, e o aluno recebe um aviso.</p>
                            @if ($writing === '')
                                <x-ui.button class="mt-3" wire:click="writeReview">Escrever relatório final</x-ui.button>
                            @endif
                        @else
                            <p class="text-sm text-noite/80">{{ $canManage ? 'Disponível depois da primeira avaliação.' : 'No fim da turma o professor escreve o parecer e fecha a trilha.' }}</p>
                        @endif
                    </article>
                </li>
            </ol>
        </x-ui.card>

        <section class="card flex flex-wrap items-center gap-x-4 gap-y-2 py-3 text-sm">
            <p class="font-semibold">Participação na turma: {{ $participation['done'] }} de {{ $participation['total'] }} atividades feitas</p>
            <p class="text-noite/80">Participar ajuda a aprender, mas não muda o nível das aptidões.</p>
        </section>
    @endif

    @if ($isOwn)
        <details class="card">
            <summary class="cursor-pointer font-marca text-lg font-semibold text-azul">Em que a trilha se baseia</summary>
            <x-trail.references class="mt-2" />
        </details>
    @endif
</div>
