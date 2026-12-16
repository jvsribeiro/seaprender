@use('App\Support\AptitudeCatalog')
@php
    $isFinal = $review !== null;
    $reached = $aptitudes->filter(fn (array $row) => $row['latest']?->isReached() ?? false)->pluck('name');
    $growing = $aptitudes->filter(fn (array $row) => $row['latest'] !== null && ! $row['latest']->isReached())->pluck('name');
    $unseen = $aptitudes->whereNull('latest')->pluck('name');
@endphp

<x-classroom-theme :theme="$classroom->theme()" class="classroom-surface trail-report">
    <div class="print:hidden">
        <x-ui.page-header title="Relatório de aptidões" :breadcrumbs="[$classroom->name => route('classrooms.show', [$classroom, 'aba' => 'trilha', 'aluno' => $student->id])]">
            <x-slot:actions>
                <x-ui.button x-data x-on:click="window.print()">Imprimir ou salvar em PDF</x-ui.button>
            </x-slot:actions>
        </x-ui.page-header>
    </div>

    <article class="trail-sheet">
        <header class="border-b-4 border-noite pb-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <x-logo class="h-9 w-auto" />
                <p class="font-marca text-lg font-semibold">{{ $isFinal ? 'Relatório final' : 'Relatório parcial' }}</p>
            </div>
            <h2 class="mt-4 wrap-anywhere font-marca text-3xl font-semibold text-azul">{{ $student->name }}</h2>
            <dl class="mt-3 grid grid-cols-1 gap-x-6 gap-y-1 text-sm sm:grid-cols-2 print:grid-cols-2">
                <div><dt class="inline font-semibold">Turma:</dt> <dd class="inline">{{ $classroom->name }}</dd></div>
                <div><dt class="inline font-semibold">Curso:</dt> <dd class="inline">{{ $classroom->course }}</dd></div>
                <div><dt class="inline font-semibold">Matéria:</dt> <dd class="inline">{{ $classroom->curricular_unit }}</dd></div>
                <div><dt class="inline font-semibold">Professor:</dt> <dd class="inline">{{ $classroom->teacher->name }}</dd></div>
                <div><dt class="inline font-semibold">Período da turma:</dt> <dd class="inline">{{ $classroom->starts_on->format('d/m/Y') }} a {{ $classroom->ends_on->format('d/m/Y') }}</dd></div>
                <div><dt class="inline font-semibold">{{ $isFinal ? 'Entregue em:' : 'Situação em:' }}</dt> <dd class="inline">{{ ($review?->created_at ?? now())->format('d/m/Y') }}</dd></div>
            </dl>
        </header>

        @if ($assessments->isEmpty())
            <x-ui.empty title="Ainda sem avaliação" sprite="trail">O relatório se forma a partir da primeira avaliação do professor.</x-ui.empty>
        @else
            <section class="trail-sheet-part">
                <h3>Resumo</h3>
                <p>
                    {{ $assessments->count() === 1 ? 'Uma avaliação' : $assessments->count().' avaliações' }}
                    {{ $assessments->count() === 1 ? 'em '.$assessments->first()->assessed_on->format('d/m/Y') : 'entre '.$assessments->first()->assessed_on->format('d/m/Y').' e '.$assessments->last()->assessed_on->format('d/m/Y') }}.
                    {{ $student->name }} mostra por conta própria {{ $summary['reached'] }} das {{ $summary['aptitudes'] }} aptidões da turma.
                    @if ($summary['improved'] > 0)
                        Desde o início, {{ $summary['improved'] === 1 ? '1 aptidão subiu' : $summary['improved'].' aptidões subiram' }} de nível.
                    @endif
                </p>
                <dl class="mt-3 grid gap-2">
                    @if ($reached->isNotEmpty())
                        <div><dt class="font-semibold">Já faz por conta própria</dt><dd>{{ $reached->join(', ', ' e ') }}.</dd></div>
                    @endif
                    @if ($growing->isNotEmpty())
                        <div><dt class="font-semibold">Ainda em desenvolvimento</dt><dd>{{ $growing->join(', ', ' e ') }}.</dd></div>
                    @endif
                    @if ($unseen->isNotEmpty())
                        <div><dt class="font-semibold">Sem avaliação</dt><dd>{{ $unseen->join(', ', ' e ') }}.</dd></div>
                    @endif
                </dl>
            </section>

            @if ($review)
                <section class="trail-sheet-part">
                    <h3>Parecer final</h3>
                    <p class="whitespace-pre-line wrap-anywhere">{{ $review->opinion }}</p>
                    @if ($review->next_step)
                        <p class="mt-2 whitespace-pre-line wrap-anywhere"><span class="font-semibold">Para seguir em frente:</span> {{ $review->next_step }}</p>
                    @endif
                </section>
            @endif

            <section class="trail-sheet-part">
                <div class="flex flex-wrap items-baseline justify-between gap-3">
                    <h3>Mapa de aptidões</h3>
                    <x-trail.legend />
                </div>
                <x-trail.charts class="mt-3" :aptitudes="$aptitudes" />
            </section>

            @if ($assessments->count() > 1)
                <section class="trail-sheet-part">
                    <h3>Evolução</h3>
                    {{-- Ten columns fit the width of the paper. A longer course goes on in another table. --}}
                    <div class="grid grid-cols-1 gap-5">
                        @foreach ($assessments->chunk(10) as $part)
                            <x-trail.evolution :aptitudes="$aptitudes" :assessments="$part" :from="$loop->index * 10 + 1" />
                        @endforeach
                    </div>
                </section>
            @endif

            <section class="trail-sheet-part">
                <h3>Avaliações e comentários</h3>
                <ol class="grid gap-4">
                    @foreach ($assessments as $assessment)
                        <li class="trail-sheet-entry" wire:key="report-{{ $assessment->id }}">
                            <p class="font-semibold">{{ $loop->iteration }}. {{ $assessment->title }} <span class="font-normal">· {{ $assessment->assessed_on->format('d/m/Y') }}</span></p>
                            <p class="text-sm">{{ collect($steps[$assessment->id] ?? [])->map(fn (array $step) => "{$step['name']}: {$step['level']->value}")->join(' · ') }}</p>
                            @if ($assessment->comment)
                                <p class="mt-1 whitespace-pre-line wrap-anywhere">{{ $assessment->comment }}</p>
                            @endif
                            @if ($assessment->next_step)
                                <p class="mt-1 whitespace-pre-line wrap-anywhere"><span class="font-semibold">Próximo passo:</span> {{ $assessment->next_step }}</p>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </section>

            <section class="trail-sheet-part">
                <h3>Participação</h3>
                <p>{{ $participation['done'] }} de {{ $participation['total'] }} atividades da turma feitas. A participação não muda o nível das aptidões.</p>
            </section>

            <section class="trail-sheet-part">
                <h3>Como ler os níveis</h3>
                <x-trail.scale />
            </section>

            <div class="trail-signatures">
                <p>{{ $classroom->teacher->name }}<span>Professor</span></p>
                <p>{{ $student->name }}<span>{{ $review?->acknowledged_at ? 'Aluno · leitura confirmada em '.$review->acknowledged_at->format('d/m/Y') : 'Aluno' }}</span></p>
            </div>

            <footer class="mt-6 border-t-2 border-noite/20 pt-3 text-xs">
                <p class="font-semibold">Fontes que orientaram a trilha</p>
                <ul class="mt-1 grid gap-1">
                    @foreach (AptitudeCatalog::REFERENCES as $reference)
                        <li>{{ $reference['citation'] }}</li>
                    @endforeach
                </ul>
            </footer>
        @endif
    </article>
</x-classroom-theme>
