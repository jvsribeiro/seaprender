@php
    $doneCount = $checklist['done']->count();
    $waiting = $checklist['pending']->concat($checklist['missed']);
@endphp

<div class="grid min-w-0 grid-cols-1 gap-5">
    <x-ui.card>
        <div class="flex min-w-0 items-center gap-3">
            <x-ui.avatar :name="$student->name" />
            <div class="min-w-0 flex-1">
                <h2 class="wrap-anywhere font-marca text-xl font-semibold text-azul">{{ $student->name }}</h2>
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

        <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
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
                <p class="text-sm font-semibold">Saldo na lojinha</p>
                <p class="font-marca text-2xl font-bold text-azul">{{ $balance }} <span class="text-sm font-semibold">SenaCoins</span></p>
            </div>
        </div>
    </x-ui.card>

    <x-ui.card title="Atividades da turma">
        <p class="mt-1 text-sm text-noite/80">Quizzes, reflexões e votações publicados na turma. As pendentes aparecem primeiro.</p>

        @if ($checklist['total'] === 0)
            <x-ui.empty title="Nenhuma atividade publicada">Publique um quiz, uma reflexão ou uma votação para acompanhar quem fez.</x-ui.empty>
        @else
            <ul class="mt-3 divide-y-2 divide-noite/10">
                @foreach ($waiting as $activity)
                    <li class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 py-2.5" wire:key="student-activity-{{ $activity['key'] }}">
                        <div class="min-w-0 flex-1 basis-56">
                            <x-ui.badge tone="muted">{{ $activity['kindLabel'] }}</x-ui.badge>
                            <p class="mt-1 wrap-anywhere font-semibold">{{ $activity['title'] }}</p>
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
