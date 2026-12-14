@php
    $lobby = $phase === \App\Models\LiveQuiz::LOBBY;
    $counting = $phase === \App\Models\LiveQuiz::COUNTDOWN;
    $answering = $phase === \App\Models\LiveQuiz::QUESTION;
    $revealed = $phase === \App\Models\LiveQuiz::REVEAL;
    $finished = $phase === \App\Models\LiveQuiz::FINISHED;
    $active = $classroom->isActive();
    $round = $room->question_index;
    $rounds = count($room->questions);
    $symbols = ['▲', '◆', '●', '■', '✦'];

    // The host walks through two steps at the reveal: the answer key, then the ranking.
    $board = $revealed && $rankings->isNotEmpty();

    // The podium is revealed from the last place to the winner; the sounds follow the same delays.
    $podium = $finished ? $rankings->take(3)->values() : collect();
    $podiumDelays = $podium->keys()->map(fn (int $place): int => 600 + ($podium->count() - 1 - $place) * 1400);
    $onPodium = $finished && $standing && $standing['points'] > 0 && $standing['position'] <= 3;
    $outcome = $roundResult['outcome'] ?? ($onPodium ? 'podium' : '');
@endphp

<div class="grid grid-cols-1 gap-4"
    @if (! $finished && $active) wire:poll.2s @endif
    data-game-phase="{{ $phase }}"
    data-game-round="{{ $round }}"
    data-game-deadline="{{ $phaseDeadline }}"
    data-game-clock="{{ $clockTimestamp }}"
    data-game-active="{{ $active ? 1 : 0 }}"
    data-game-host="{{ $canManage ? 1 : 0 }}"
    data-game-players="{{ $playerCount }}"
    data-game-outcome="{{ $outcome }}"
    data-game-podium="{{ $podiumDelays->implode(',') }}"
    x-data="sePergunta"
    x-on:fullscreenchange.window="fullscreen = document.fullscreenElement === $refs.stage"
>
    <x-ui.breadcrumbs title="Se Pergunta" :items="[$classroom->name => route('classrooms.show', ['classroom' => $classroom, 'aba' => 'se-pergunta'])]" />

    @if ($canManage)
        <div class="flex flex-wrap gap-2">
            @include('livewire.quizzes.mural-publication')
            @unless ($finished)
                <x-ui.confirm title="Encerrar a partida?" label="Encerrar partida" action="finish">
                    <x-slot:trigger><x-ui.button variant="secondary">Encerrar partida</x-ui.button></x-slot:trigger>
                    A classificação será calculada com as respostas recebidas.
                </x-ui.confirm>
            @endunless
        </div>
    @endif

    <x-classroom-theme :theme="$theme" class="se-pergunta-stage" x-ref="stage">
        <div wire:ignore>
            <audio x-ref="soundtrack" preload="none" loop x-on:error="audioError = true">
                <source src="{{ asset('audio/quiz-celestial-8-bit.mp3') }}" type="audio/mpeg">
            </audio>
        </div>
        <div class="game-frame relative grid grid-cols-1 gap-5 p-4 sm:p-7">
            <header class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <x-se-perguntar-logo class="mb-2 w-40 max-w-full sm:w-48" />
                    @if ($room->game_settings['topic'])
                        <p class="game-kicker">{{ $room->game_settings['topic'] }}</p>
                    @endif
                    <h1 class="mt-1 wrap-anywhere font-marca text-3xl font-bold sm:text-4xl">{{ $room->title }}</h1>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="game-pill">{{ $playerCount }} {{ $playerCount === 1 ? 'jogador' : 'jogadores' }}</span>
                    @if (! $finished && $active)
                        <button type="button" class="game-pill game-pill-button" x-on:click="toggleMusic" x-bind:aria-pressed="soundOn.toString()" x-text="soundOn ? 'Desligar som' : 'Ligar som'">Ligar som</button>
                    @endif
                    @if ($canManage)
                        <button type="button" class="game-pill game-pill-button" x-on:click="toggleFullscreen" x-text="fullscreen ? 'Sair da tela cheia' : 'Tela cheia'">Tela cheia</button>
                    @endif
                </div>
            </header>

            <p class="text-sm" x-cloak x-show="fullscreenError" role="status">O navegador recusou a tela cheia. A partida pode continuar aqui.</p>
            <p class="text-sm" x-cloak x-show="audioError" role="status">A música não iniciou. Tente usar o botão Ligar som.</p>
            @foreach (['room', 'classroom'] as $field)
                @error($field) <p class="game-panel p-3 font-semibold" role="alert">{{ $message }}</p> @enderror
            @endforeach
            @unless ($active)
                <p class="game-panel p-3" role="status">Esta turma foi encerrada.</p>
            @endunless

            @if ($lobby)
                <section class="game-panel game-enter grid grid-cols-1 gap-5 p-4 sm:p-8" wire:key="game-lobby">
                    <div class="game-scene" aria-hidden="true">
                        <x-pixel name="cloud" class="game-sprite game-sprite-drift w-12" />
                        <x-pixel name="star" class="game-sprite game-sprite-twinkle w-6" />
                        <x-pixel name="coin" class="game-sprite game-sprite-spin w-7" />
                        <x-pixel name="trophy" class="game-sprite game-sprite-hop w-14" />
                        <x-pixel name="coin" class="game-sprite game-sprite-spin w-7" />
                        <x-pixel name="star" class="game-sprite game-sprite-twinkle w-6" />
                        <x-pixel name="cloud" class="game-sprite game-sprite-drift w-12" />
                    </div>
                    <div class="grid justify-items-center gap-2 text-center">
                        <h2 class="font-marca text-3xl font-bold sm:text-4xl">Sala de espera</h2>
                        @if ($room->game_settings['intro'])
                            <p class="max-w-xl wrap-anywhere">{{ $room->game_settings['intro'] }}</p>
                        @endif
                        <p class="text-sm">{{ $rounds }} {{ $rounds === 1 ? 'pergunta' : 'perguntas' }} · {{ $room->seconds_per_question }} segundos por pergunta</p>
                    </div>

                    @if ($canManage && $active)
                        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                            <div class="game-card min-w-0 p-4">
                                <h3 class="game-kicker game-kicker-dark">Como entrar</h3>
                                <ol class="game-steps mt-3">
                                    <li><span class="game-step-number" aria-hidden="true">1</span><span class="min-w-0 wrap-anywhere">Abra o ZeraFase e entre na turma <strong>{{ $classroom->name }}</strong>.</span></li>
                                    <li><span class="game-step-number" aria-hidden="true">2</span><span class="min-w-0">Toque no aviso <strong>Se Pergunta</strong> no topo da turma ou na publicação do mural.</span></li>
                                    <li><span class="game-step-number" aria-hidden="true">3</span><span class="min-w-0">Toque em <strong>Entrar no jogo</strong> e olhe para o telão.</span></li>
                                </ol>
                            </div>
                            <div class="game-card min-w-0 p-4">
                                <h3 class="game-kicker game-kicker-dark"><span role="status">{{ $playerCount === 0 ? 'Ninguém entrou ainda' : ($playerCount === 1 ? '1 jogador na sala' : $playerCount.' jogadores na sala') }}</span></h3>
                                @if ($lobbyPlayers->isEmpty())
                                    <p class="mt-3 flex flex-wrap items-center gap-2">Aguardando os primeiros jogadores <span class="game-wait" aria-hidden="true"><i></i><i></i><i></i></span></p>
                                @else
                                    <ul class="game-players mt-3">
                                        @foreach ($lobbyPlayers as $playerId => $playerName)
                                            <li class="game-chip" wire:key="game-lobby-player-{{ $playerId }}">{{ $playerName }}</li>
                                        @endforeach
                                    </ul>
                                    @if ($playerCount > $lobbyPlayers->count())
                                        <p class="mt-2 text-sm font-semibold">e mais {{ $playerCount - $lobbyPlayers->count() }}</p>
                                    @endif
                                @endif
                            </div>
                        </div>
                        <div class="grid justify-items-center gap-2 text-center">
                            <x-ui.button wire:click="advance(0, 'lobby')" x-on:click="startMusic" wire:loading.attr="disabled" :disabled="$playerCount < 1">Começar jogo</x-ui.button>
                            <p class="max-w-xl text-sm">Quem acerta mais rápido ganha mais: de 500 a 1000 pontos por acerto, com bônus para acertos seguidos.</p>
                        </div>
                    @elseif ($isPlayer)
                        <div class="grid justify-items-center gap-2 text-center">
                            <p class="font-marca text-xl font-bold" role="status">Você entrou. Aguarde o professor começar.</p>
                            <span class="game-wait" aria-hidden="true"><i></i><i></i><i></i></span>
                            <p class="max-w-xl text-sm">Responda rápido: cada acerto vale de 500 a 1000 pontos e acertos seguidos dão bônus.<span x-show="! soundOn"> Use o botão Ligar som para ouvir os efeitos.</span></p>
                        </div>
                    @elseif ($canJoin)
                        <x-ui.button class="justify-self-center" wire:click="join" wire:loading.attr="disabled">Entrar no jogo</x-ui.button>
                    @endif
                </section>
            @elseif ($counting)
                <section class="game-countdown game-enter grid justify-items-center gap-4 px-4 py-9 text-center" wire:key="game-countdown-{{ $round }}">
                    <p class="game-kicker">Pergunta {{ $round + 1 }} de {{ $rounds }}</p>
                    <h2 class="font-marca text-3xl font-bold sm:text-5xl">Prepare-se!</h2>
                    <div class="game-countdown-ring">
                        <x-pixel name="star" class="game-sprite game-sprite-twinkle w-7" />
                        <div class="game-countdown-number font-marca" role="timer" aria-label="Contagem regressiva" x-text="secondsLeft ? Math.min(secondsLeft, 3) : 'Já!'">{{ min(3, $secondsLeft) }}</div>
                        <x-pixel name="star" class="game-sprite game-sprite-twinkle w-7" />
                    </div>
                    @if ($canJoin && ! $isPlayer)
                        <x-ui.button wire:click="join" wire:loading.attr="disabled">Entrar no jogo</x-ui.button>
                    @endif
                </section>
            @elseif ($question)
                <section class="game-enter grid grid-cols-1 gap-3" wire:key="game-round-{{ $round }}-{{ $phase }}">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="game-pill">Pergunta {{ $round + 1 }} de {{ $rounds }}</span>
                        @if ($answering)
                            @if ($canManage)
                                <span class="game-pill" role="status">{{ $answered }} de {{ $playerCount }} responderam</span>
                            @endif
                            <span class="game-pill game-seconds" x-bind:class="{ 'game-seconds-low': secondsLeft <= 5 }" x-text="secondsLeft + ' s'">{{ $secondsLeft }} s</span>
                        @else
                            <span class="game-pill">Gabarito · {{ $answered }} {{ $answered === 1 ? 'resposta' : 'respostas' }}</span>
                        @endif
                    </div>
                    @if ($answering)
                        <progress class="game-timer h-3 w-full" value="{{ $secondsLeft }}" x-bind:value="remainingMs / 1000" max="{{ $room->seconds_per_question }}" aria-label="Tempo restante"></progress>
                    @endif

                    @if ($roundResult)
                        @php
                            $feedback = [
                                'correct' => 'Acertou!',
                                'wrong' => 'Não foi dessa vez',
                                'timeout' => 'Tempo esgotado',
                            ][$roundResult['outcome']];
                        @endphp
                        <div class="game-feedback grid justify-items-center gap-2 p-4 text-center sm:p-6" data-outcome="{{ $roundResult['outcome'] }}" role="status" wire:key="game-feedback-{{ $round }}">
                            <div class="game-feedback-art" aria-hidden="true">
                                @if ($roundResult['outcome'] === 'correct')
                                    <x-pixel name="star" class="game-sprite game-sprite-twinkle w-6" />
                                    <x-pixel name="coin" class="game-sprite game-sprite-jump w-8" />
                                    <x-pixel name="coin" class="game-sprite game-sprite-jump w-10" />
                                    <x-pixel name="coin" class="game-sprite game-sprite-jump w-8" />
                                    <x-pixel name="star" class="game-sprite game-sprite-twinkle w-6" />
                                @else
                                    <span class="game-cloud">
                                        <x-pixel name="cloud" class="game-sprite game-sprite-drift w-16" />
                                        @if ($roundResult['outcome'] === 'wrong')
                                            <span class="game-rain"><i></i><i></i><i></i></span>
                                        @else
                                            <span class="game-zzz font-pixel"><i>z</i><i>z</i><i>z</i></span>
                                        @endif
                                    </span>
                                @endif
                            </div>
                            <p class="font-marca text-3xl font-bold sm:text-5xl">{{ $feedback }}</p>
                            <p class="game-points font-marca text-4xl font-bold tabular-nums sm:text-6xl">+{{ $roundResult['points'] }} <span class="text-lg sm:text-2xl">{{ $roundResult['points'] === 1 ? 'ponto' : 'pontos' }}</span></p>
                            @if ($roundResult['bonus'] > 0)
                                <p class="text-sm font-bold">Inclui +{{ $roundResult['bonus'] }} de bônus pela sequência.</p>
                            @endif
                            @if ($roundResult['streak'] >= 2)
                                <p class="game-streak font-bold">
                                    <span class="game-streak-stars" aria-hidden="true">
                                        @for ($star = 0; $star < min(5, $roundResult['streak']); $star++)
                                            <x-pixel name="star" class="game-sprite game-sprite-twinkle w-5" />
                                        @endfor
                                    </span>
                                    Sequência de {{ $roundResult['streak'] }} acertos
                                </p>
                            @elseif ($roundResult['outcome'] === 'correct')
                                <p class="text-sm font-semibold">Acerte a próxima para começar uma sequência com bônus.</p>
                            @else
                                <p class="text-sm font-semibold">A próxima pergunta é uma nova chance.</p>
                            @endif
                            <p class="font-semibold">Total: {{ $standing['points'] }} pontos · Você está em {{ $standing['position'] }}º de {{ $standing['players'] }}</p>
                        </div>
                    @endif

                    <div class="grid grid-cols-1 gap-3" @if ($board) x-show="boardRound !== {{ $round }}" @endif>
                        <h2 class="game-panel wrap-anywhere p-4 text-center font-marca text-xl font-bold sm:p-6 sm:text-3xl">{{ $question['prompt'] }}</h2>

                        @if ($canJoin && ! $isPlayer)
                            <x-ui.button class="justify-self-start" wire:click="join" wire:loading.attr="disabled">Entrar no jogo</x-ui.button>
                        @endif

                        <ol class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                            @foreach ($question['options'] as $choice => $option)
                                @php
                                    $correct = $revealed && ($question['correct'] ?? null) === $choice;
                                    $votes = (int) $choiceCounts->get($choice, 0);
                                @endphp
                                <li class="min-w-0" wire:key="game-answer-{{ $round }}-{{ $choice }}">
                                    @if ($answering && $isPlayer && $canJoin && $ownAnswer === null)
                                        <button type="button" class="game-option game-option-button" data-option="{{ $choice }}" wire:click="answer({{ $round }}, {{ $choice }})" x-on:click="playEffect('lock')" x-bind:disabled="remainingMs <= 0" wire:loading.attr="disabled" wire:target="answer">
                                            <span class="game-symbol" aria-hidden="true">{{ $symbols[$choice] ?? '✦' }}</span>
                                            <span class="min-w-0 wrap-anywhere"><span class="sr-only">Alternativa </span>{{ chr(65 + $choice) }}. {{ $option }}</span>
                                        </button>
                                    @else
                                        <div @class(['game-option', 'game-option-correct' => $correct, 'game-option-dim' => $revealed && ! $correct, 'game-option-own' => $ownAnswer === $choice]) data-option="{{ $choice }}">
                                            <span class="game-symbol" aria-hidden="true">{{ $symbols[$choice] ?? '✦' }}</span>
                                            <div class="min-w-0 flex-1 wrap-anywhere">
                                                <p>{{ chr(65 + $choice) }}. {{ $option }}</p>
                                                @if ($revealed)
                                                    <div class="game-bar mt-1.5" aria-hidden="true">
                                                        <span class="game-bar-fill" style="--game-share: {{ $answered > 0 ? round($votes / $answered * 100) : 0 }}%"></span>
                                                    </div>
                                                    <p class="mt-1 text-xs">{{ $correct ? '✓ Resposta correta · ' : '' }}{{ $votes }} {{ $votes === 1 ? 'resposta' : 'respostas' }}</p>
                                                @endif
                                                @if ($ownAnswer === $choice)
                                                    <p class="mt-1 text-xs">Sua resposta</p>
                                                @endif
                                            </div>
                                        </div>
                                    @endif
                                </li>
                            @endforeach
                        </ol>

                        @if ($revealed && $question['explanation'])
                            <p class="game-panel whitespace-pre-wrap wrap-anywhere p-3">{{ $question['explanation'] }}</p>
                        @endif

                        @if ($canManage && $active)
                            <div class="flex flex-wrap items-center gap-3">
                                @if ($answering)
                                    <x-ui.button wire:click="advance({{ $round }}, 'question')" wire:loading.attr="disabled">Revelar resposta</x-ui.button>
                                @elseif ($board)
                                    <x-ui.button x-ref="openBoard" x-on:click="openBoard({{ $round }})">Ver placar</x-ui.button>
                                @else
                                    <x-ui.button wire:click="advance({{ $round }}, 'reveal')" wire:loading.attr="disabled">
                                        {{ $round + 1 < $rounds ? 'Próxima pergunta' : 'Mostrar pódio' }}
                                    </x-ui.button>
                                @endif
                            </div>
                        @elseif ($answering && $ownAnswer !== null)
                            <p role="status" class="flex flex-wrap items-center gap-2 font-semibold">
                                Resposta registrada. Aguarde o gabarito.
                                <span class="game-wait" aria-hidden="true"><i></i><i></i><i></i></span>
                            </p>
                        @endif
                    </div>

                    @if ($board)
                        <div class="game-panel grid grid-cols-1 gap-4 p-4 sm:p-6" x-cloak x-show="boardRound === {{ $round }}" wire:key="game-board-{{ $round }}">
                            <div class="flex flex-wrap items-center gap-3">
                                <x-pixel name="trophy" class="game-sprite game-sprite-hop w-10 shrink-0" />
                                <div class="min-w-0">
                                    <p class="game-kicker game-kicker-dark">Depois da pergunta {{ $round + 1 }} de {{ $rounds }}</p>
                                    <h2 class="font-marca text-2xl font-bold sm:text-4xl">Placar</h2>
                                </div>
                            </div>
                            <ol class="grid grid-cols-1 gap-2">
                                @foreach ($rankings as $player)
                                    <li class="game-board-row" style="--game-delay: {{ $loop->index * 140 }}ms" wire:key="game-board-{{ $round }}-{{ $player->id }}">
                                        <span class="game-board-rank">{{ $player->rank }}º</span>
                                        <span class="min-w-0 flex-1 wrap-anywhere font-semibold">{{ \App\Support\ClassroomDisplayName::abbreviate($player->name) }}</span>
                                        <span class="shrink-0 font-marca text-xl font-bold tabular-nums sm:text-2xl">{{ $player->points }}</span>
                                    </li>
                                @endforeach
                            </ol>
                            @if ($active)
                                <div class="flex flex-wrap items-center gap-3">
                                    <x-ui.button x-ref="nextRound" wire:click="advance({{ $round }}, 'reveal')" wire:loading.attr="disabled">Próxima pergunta</x-ui.button>
                                    <x-ui.button variant="secondary" x-on:click="closeBoard">Voltar ao gabarito</x-ui.button>
                                </div>
                            @endif
                        </div>
                    @endif
                </section>
            @else
                <section class="game-panel game-results game-enter grid grid-cols-1 justify-items-center gap-4 p-4 text-center sm:p-8" wire:key="game-results">
                    @if ($podium->isNotEmpty() || $onPodium)
                        <div class="game-confetti" style="--game-delay: {{ $podiumDelays->max() ?? 0 }}ms" aria-hidden="true">
                            @for ($piece = 0; $piece < 14; $piece++)<i></i>@endfor
                        </div>
                    @endif
                    <div class="game-feedback-art" aria-hidden="true">
                        <x-pixel name="star" class="game-sprite game-sprite-twinkle w-6" />
                        <x-pixel name="trophy" class="game-sprite game-sprite-hop w-14" />
                        <x-pixel name="star" class="game-sprite game-sprite-twinkle w-6" />
                    </div>
                    <h2 class="font-marca text-3xl font-bold sm:text-4xl">{{ $canManage ? 'Pódio da partida' : 'Fim de jogo' }}</h2>
                    @if ($canManage && $rankings->isNotEmpty())
                        <ol class="game-podium-stage">
                            @foreach ($podium as $player)
                                <li class="game-podium min-w-0 p-3" data-place="{{ $loop->iteration }}" style="--game-delay: {{ $podiumDelays[$loop->index] }}ms" wire:key="game-podium-{{ $player->id }}">
                                    <p class="font-marca text-3xl font-bold tabular-nums sm:text-4xl">{{ $player->rank }}º</p>
                                    <p class="wrap-anywhere font-semibold sm:text-lg">{{ \App\Support\ClassroomDisplayName::abbreviate($player->name) }}</p>
                                    <p class="text-sm font-bold">{{ $player->points }} pontos</p>
                                </li>
                            @endforeach
                        </ol>
                        @if ($rankings->count() > 3)
                            <ol class="grid w-full max-w-2xl grid-cols-1 gap-2 text-left" start="4">
                                @foreach ($rankings->slice(3) as $player)
                                    <li class="game-board-row" style="--game-delay: {{ ($podiumDelays->max() ?? 0) + 600 }}ms" wire:key="game-rank-{{ $player->id }}">
                                        <span class="game-board-rank">{{ $player->rank }}º</span>
                                        <span class="min-w-0 flex-1 wrap-anywhere font-semibold">{{ \App\Support\ClassroomDisplayName::abbreviate($player->name) }}</span>
                                        <span class="shrink-0 font-marca text-xl font-bold tabular-nums">{{ $player->points }}</span>
                                    </li>
                                @endforeach
                            </ol>
                        @endif
                        <p class="max-w-xl text-sm">Classificação com até 10 jogadores.</p>
                        @include('livewire.quizzes.room-points')
                    @elseif ($isPlayer)
                        <p class="game-points font-marca text-4xl font-bold tabular-nums sm:text-6xl">{{ $ownScore }} pontos</p>
                        <p class="font-marca text-xl font-bold">Você ficou em {{ $standing['position'] }}º de {{ $standing['players'] }}</p>
                        @if ($shopReward > 0)
                            <p class="flex flex-wrap items-center justify-center gap-2 font-semibold">
                                <x-pixel name="coin" class="game-sprite game-sprite-spin w-6" />
                                +{{ $shopReward }} {{ $shopReward === 1 ? 'SenaCoin' : 'SenaCoins' }} na loja da turma{{ $pointsPending ? ' quando o professor liberar' : '' }}
                            </p>
                        @endif
                    @else
                        <p class="text-sm">A partida foi encerrada.</p>
                    @endif
                    @if ($canManage)
                        <x-ui.button variant="secondary" :href="route('classrooms.show', ['classroom' => $classroom, 'aba' => 'se-pergunta'])">Voltar ao Se Pergunta</x-ui.button>
                    @else
                        <x-ui.button :href="route('classrooms.show', $classroom)">Voltar para a turma</x-ui.button>
                    @endif
                </section>

                @if ($answerKey)
                    @include('livewire.quizzes.answer-key')
                @elseif (! $canManage)
                    <p class="card w-full text-center">O professor ainda não mostrou o gabarito. Quando mostrar, chega um aviso no sininho.</p>
                @endif
            @endif
        </div>
    </x-classroom-theme>
</div>
