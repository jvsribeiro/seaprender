<div>
    <x-ui.page-header title="Meus SenaCoins" subtitle="Quanto você tem em cada turma e como ganhou." />

    <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2">
        <x-ui.stat label="SenaCoins nas turmas em andamento" :value="$total" sprite="coin" />
        <x-ui.stat :label="'Ganhos nos últimos '.\App\Support\StudentPoints::RECENT_DAYS.' dias'" :value="'+'.$recent" sprite="star" />
    </div>

    @if ($balances->isEmpty())
        <div class="card">
            <x-ui.empty title="Você ainda não está em nenhuma turma" sprite="coin">
                <a class="font-semibold text-azul underline underline-offset-2" href="{{ route('classrooms.browse') }}" wire:navigate>Procure uma turma</a> para começar a juntar SenaCoins.
            </x-ui.empty>
        </div>
    @else
        <div class="grid grid-cols-1 gap-5 xl:grid-cols-2">
            @foreach ($balances as $row)
                @php($classroom = $row['classroom'])
                <section class="card" wire:key="points-{{ $classroom->id }}" aria-labelledby="pontos-turma-{{ $classroom->id }}">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h2 id="pontos-turma-{{ $classroom->id }}" class="wrap-anywhere font-marca text-xl font-semibold text-azul">{{ $classroom->name }}</h2>
                            @unless ($classroom->isActive())
                                <p class="text-sm text-noite/75">Turma encerrada. A lojinha não aceita resgates.</p>
                            @endunless
                        </div>
                        <p class="points-balance"><span class="font-marca text-3xl font-bold tabular-nums">{{ $row['balance'] }}</span> <span class="text-sm font-semibold">{{ $row['balance'] === 1 ? 'SenaCoin' : 'SenaCoins' }}</span></p>
                    </div>

                    @if ($history[$classroom->id]->isEmpty())
                        <p class="mt-3 text-sm">Nenhum SenaCoin ainda. Responda quizzes e formulários, jogue o Se Pergunta e participe do mural.</p>
                    @else
                        <ul class="mt-3 divide-y-2 divide-noite/10">
                            @foreach ($history[$classroom->id] as $entry)
                                <li class="flex items-center gap-3 py-2" wire:key="entry-{{ $entry->id }}">
                                    <span @class(['w-16 shrink-0 text-right font-marca text-lg font-bold tabular-nums', 'text-azul' => $entry->amount > 0, 'text-erro' => $entry->amount < 0])>{{ $entry->amount > 0 ? '+' : '' }}{{ $entry->amount }}</span>
                                    <span class="min-w-0 flex-1 wrap-anywhere text-sm">{{ $entry->reason }}</span>
                                    <span class="shrink-0 text-xs text-noite/70">{{ \Illuminate\Support\Carbon::parse($entry->created_at)->diffForHumans() }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    @if ($classroom->isActive())
                        <x-ui.button class="mt-4" :href="route('classrooms.show', [$classroom, 'aba' => 'loja'])">Abrir a lojinha</x-ui.button>
                    @endif
                </section>
            @endforeach
        </div>
    @endif
</div>
