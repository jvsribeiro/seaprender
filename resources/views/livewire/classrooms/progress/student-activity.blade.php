@php
    $doneCount = $checklist['done']->count();
    $waiting = $checklist['pending']->concat($checklist['missed']);
@endphp

<div class="grid min-w-0 grid-cols-1 gap-5">
    <x-ui.card>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex min-w-0 flex-1 basis-72 items-center gap-3">
                <x-ui.avatar :name="$student->name" />
                <div class="min-w-0 flex-1">
                    <h2 id="desempenho-do-aluno" tabindex="-1" class="wrap-anywhere font-marca text-xl font-semibold text-azul">{{ $student->name }}</h2>
                    @if ($student->last_seen_at)
                        <p class="text-sm">Último acesso à plataforma {{ $student->last_seen_at->diffForHumans() }} <span class="text-noite/75">({{ $student->last_seen_at->format('d/m/Y · H:i') }})</span></p>
                    @else
                        <p class="text-sm font-semibold text-erro">Nunca acessou a plataforma</p>
                    @endif
                    @if ($visitedAt)
                        <p class="text-sm">Abriu esta turma pela última vez em {{ $visitedAt->format('d/m/Y · H:i') }}</p>
                    @elseif ($student->last_seen_at)
                        <p class="text-sm font-semibold text-erro">Ainda não abriu esta turma</p>
                    @endif
                </div>
            </div>
            @if ($classroom->trail_enabled)
                <x-ui.button variant="secondary" :href="route('classrooms.show', [$classroom, 'aba' => 'trilha', 'aluno' => $student->id])">Ver trilha de aptidões</x-ui.button>
            @endif
        </div>

        <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 2xl:grid-cols-4">
            <div class="min-w-0 border-2 border-noite/10 bg-creme/50 p-3">
                <p class="text-sm font-semibold">Atividades feitas</p>
                <p class="font-marca text-2xl font-bold text-azul">{{ $doneCount }} <span class="text-sm font-semibold">de {{ $checklist['total'] }}</span></p>
                <progress class="h-2 w-full accent-azul" value="{{ $doneCount }}" max="{{ max(1, $checklist['total']) }}" aria-label="Atividades feitas por {{ $student->name }}"></progress>
            </div>
            <div class="min-w-0 border-2 border-noite/10 bg-creme/50 p-3">
                <p class="text-sm font-semibold">Publicações do mural abertas</p>
                <p class="font-marca text-2xl font-bold text-azul">{{ min($muralSeen, $muralTotal) }} <span class="text-sm font-semibold">de {{ $muralTotal }}</span></p>
            </div>
            <div class="min-w-0 border-2 border-noite/10 bg-creme/50 p-3">
                <p class="text-sm font-semibold">SenaCoins ganhos</p>
                <p class="font-marca text-2xl font-bold text-azul">{{ $points['earned'] }}</p>
                <p class="text-xs font-semibold text-noite/75">Desde que entrou na turma</p>
            </div>
            <div class="min-w-0 border-2 border-noite/10 bg-creme/50 p-3">
                <p class="text-sm font-semibold">Saldo na lojinha</p>
                <p class="font-marca text-2xl font-bold text-azul">{{ $points['balance'] }} <span class="text-sm font-semibold">SenaCoins</span></p>
                @if ($points['shop'] < 0)
                    <p class="text-xs font-semibold text-noite/75">Já gastou {{ -$points['shop'] }} em brindes</p>
                @endif
            </div>
        </div>
    </x-ui.card>

    <x-ui.card title="Atividades da turma">
        <p class="mt-1 text-sm text-noite/80">Quizzes, formulários e posts do mural que contam como atividade. As pendentes aparecem primeiro.</p>

        @if ($checklist['total'] === 0)
            <x-ui.empty title="Nenhuma atividade publicada">Publique um quiz, um formulário ou um post que conta como atividade para acompanhar quem fez.</x-ui.empty>
        @else
            <ul class="mt-3 divide-y-2 divide-noite/10">
                @foreach ($waiting as $activity)
                    <li class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 py-2.5" wire:key="student-activity-{{ $activity['key'] }}">
                        <div class="min-w-0 flex-1 basis-56">
                            <x-ui.badge tone="muted">{{ $activity['kindLabel'] }}</x-ui.badge>
                            <p class="mt-1 wrap-anywhere font-semibold">{{ $activity['title'] }}</p>
                            @if ($activity['due_on'])
                                <p class="text-sm">Entrega até {{ $activity['due_on']->format('d/m/Y') }}</p>
                            @endif
                        </div>
                        @if ($activity['open'])
                            <span class="badge bg-pessego text-noite">Pendente</span>
                        @else
                            <span class="badge badge-muted">Encerrada sem resposta</span>
                        @endif
                    </li>
                @endforeach
                @foreach ($checklist['done'] as $activity)
                    <li class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 py-2.5" wire:key="student-activity-{{ $activity['key'] }}">
                        <div class="min-w-0 flex-1 basis-56">
                            <x-ui.badge tone="muted">{{ $activity['kindLabel'] }}</x-ui.badge>
                            <p class="mt-1 wrap-anywhere font-semibold">{{ $activity['title'] }}</p>
                            @if ($activity['detail'])
                                <p class="text-sm">{{ $activity['detail'] }}</p>
                            @endif
                        </div>
                        <div class="text-right">
                            <x-ui.badge>Feito</x-ui.badge>
                            @if ($activity['at'])
                                <p class="mt-0.5 text-xs font-semibold text-noite/75"><time datetime="{{ $activity['at']->toIso8601String() }}">{{ $activity['at']->format('d/m/Y · H:i') }}</time></p>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.card>

    @if ($games->isNotEmpty())
        <x-ui.card title="Partidas ao vivo">
            <ul class="mt-2 divide-y-2 divide-noite/10">
                @foreach ($games as $game)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-2.5" wire:key="student-game-{{ $game->id }}">
                        <p class="min-w-0 wrap-anywhere font-semibold">{{ $game->title }}</p>
                        <p class="text-sm font-semibold text-azul">{{ $game->points }} pontos na partida</p>
                    </li>
                @endforeach
            </ul>
        </x-ui.card>
    @endif

    <x-ui.card title="De onde vieram os SenaCoins">
        <p class="mt-1 text-sm text-noite/80">Cada ponto que o aluno ganhou ou gastou nesta turma, do mais recente para o mais antigo.</p>

        <dl class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-3">
            <div class="min-w-0 border-2 border-noite/10 p-2.5">
                <dt class="text-sm font-semibold">Atividades e jogos</dt>
                <dd class="font-marca text-xl font-bold tabular-nums text-azul">{{ $points['activities'] > 0 ? '+' : '' }}{{ $points['activities'] }}</dd>
                <dd class="text-xs text-noite/75">Quizzes, formulários, reflexões, votações e partidas ao vivo</dd>
            </div>
            <div class="min-w-0 border-2 border-noite/10 p-2.5">
                <dt class="text-sm font-semibold">Dados pelo professor</dt>
                <dd @class(['font-marca text-xl font-bold tabular-nums', 'text-azul' => $points['teacher'] >= 0, 'text-erro' => $points['teacher'] < 0])>{{ $points['teacher'] > 0 ? '+' : '' }}{{ $points['teacher'] }}</dd>
                <dd class="text-xs text-noite/75">Participação, ajuda aos colegas, sorteios e outros motivos</dd>
            </div>
            <div class="min-w-0 border-2 border-noite/10 p-2.5">
                <dt class="text-sm font-semibold">Lojinha</dt>
                <dd @class(['font-marca text-xl font-bold tabular-nums', 'text-azul' => $points['shop'] >= 0, 'text-erro' => $points['shop'] < 0])>{{ $points['shop'] > 0 ? '+' : '' }}{{ $points['shop'] }}</dd>
                <dd class="text-xs text-noite/75">Brindes resgatados, já descontados os estornos</dd>
            </div>
        </dl>

        @if ($pointHistory->isEmpty())
            <x-ui.empty title="Nenhum SenaCoin ainda" sprite="coin">Os pontos aparecem aqui quando o aluno faz atividades, joga ou recebe SenaCoins do professor.</x-ui.empty>
        @else
            <ul class="mt-4 divide-y-2 divide-noite/10">
                @foreach ($pointHistory as $entry)
                    @php
                        $source = match (true) {
                            $entry->reward_redemption_id !== null && $entry->amount < 0 => 'Resgate na lojinha',
                            $entry->reward_redemption_id !== null => 'Estorno'.($entry->actor_name ? ' de '.$entry->actor_name : ''),
                            $entry->actor_id === null => 'Automático',
                            default => 'Dado por '.($entry->actor_name ?? 'conta excluída'),
                        };
                        $at = \Illuminate\Support\Carbon::parse($entry->created_at);
                    @endphp
                    <li class="flex items-center gap-3 py-2.5" wire:key="student-points-{{ $entry->id }}">
                        <span @class(['w-16 shrink-0 text-right font-marca text-lg font-bold tabular-nums', 'text-azul' => $entry->amount > 0, 'text-erro' => $entry->amount < 0])>{{ $entry->amount > 0 ? '+' : '' }}{{ $entry->amount }}</span>
                        <div class="min-w-0 flex-1">
                            <p class="wrap-anywhere font-semibold">{{ $entry->reason }}</p>
                            <p class="text-sm text-noite/75">{{ $source }} · <time datetime="{{ $at->toIso8601String() }}">{{ $at->format('d/m/Y · H:i') }}</time></p>
                        </div>
                    </li>
                @endforeach
            </ul>
            <div class="mt-4">{{ $pointHistory->links('components.ui.pagination') }}</div>
        @endif
    </x-ui.card>

    <x-ui.card title="O que fez por último">
        <p class="mt-1 text-sm text-noite/80">Entradas na plataforma e ações registradas nesta turma, da mais recente para a mais antiga.</p>

        @if ($logs->isEmpty())
            <x-ui.empty title="Nada registrado ainda">Quando o aluno entrar e participar, o histórico aparece aqui.</x-ui.empty>
        @else
            @include('livewire.classrooms.progress.timeline', ['logs' => $logs, 'keyPrefix' => 'student-log', 'showActor' => false])
            <div class="mt-4">{{ $logs->links('components.ui.pagination') }}</div>
        @endif
    </x-ui.card>
</div>
