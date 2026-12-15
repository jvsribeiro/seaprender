@php($total = count($post->cards ?? []))

<section class="tool-stage mt-4 grid grid-cols-1 gap-3 border-2 border-noite/10 bg-creme/50 p-3 sm:p-4" x-data="toolStage" x-on:fullscreenchange.window="syncFullscreen()">
    @error('response')
        <p class="alert" role="alert">{{ $message }}</p>
    @enderror

    <div class="flex flex-wrap items-center justify-between gap-2">
        <x-ui.badge>{{ $total }} cartões</x-ui.badge>
        @if ($canManage)
            <button type="button" class="chip" aria-pressed="false" x-bind:aria-pressed="fullscreen" x-on:click="toggleFullscreen()">
                <span x-text="fullscreen ? 'Sair da tela cheia' : 'Tela cheia'">Tela cheia</span>
            </button>
        @endif
    </div>
    @if ($canManage)
        <p class="text-sm" x-cloak x-show="fullscreenError" role="status">O navegador recusou a tela cheia. Os cartões continuam funcionando aqui.</p>
    @endif

    @if ($ownMissed !== null)
        <p class="text-sm font-semibold text-azul" role="status">
            @if ($ownMissed === 0)
                <span aria-hidden="true">✓</span> Você terminou e já sabe todos os cartões.
            @else
                <span aria-hidden="true">✓</span> Você terminou. Na última vez, separou {{ $ownMissed === 1 ? '1 cartão' : $ownMissed.' cartões' }} para rever.
            @endif
        </p>
    @endif

    {{-- The round lives in the browser. The server only hears about it when the student reaches the end of the deck. --}}
    <div wire:ignore x-data="reviewCards" data-cards="{{ json_encode($post->cards) }}" data-recorded="{{ $isRecorded ? 'true' : 'false' }}" class="grid grid-cols-1 gap-3">
        <div x-show="stage === 'start'" class="grid justify-items-start gap-3">
            <p class="text-sm">Leia a frente, pense na resposta e vire o cartão para conferir.</p>
            <button type="button" class="btn-px btn-sm" data-sfx="pop" x-on:click="start()">{{ $ownMissed === null ? 'Começar' : 'Estudar de novo' }}</button>
        </div>

        <div x-cloak x-show="stage === 'card'" class="grid grid-cols-1 gap-3">
            <div>
                <p class="text-sm font-semibold" x-text="`Cartão ${position + 1} de ${queue.length}`"></p>
                <progress class="mt-1 block h-2 w-full accent-azul" x-bind:value="position" x-bind:max="queue.length" aria-hidden="true"></progress>
            </div>

            <button type="button" class="review-card" x-ref="card" x-bind:class="{ 'review-card-flipped': flipped, 'review-card-turning': turning }" data-sfx="pop" x-on:click="flip()">
                <span class="review-card-inner">
                    <span class="review-card-face" x-bind:aria-hidden="flipped ? 'true' : 'false'">
                        <span class="review-card-side">Frente</span>
                        <span class="review-card-text" x-text="card.front"></span>
                    </span>
                    <span class="review-card-face review-card-back" x-bind:aria-hidden="flipped ? 'false' : 'true'">
                        <span class="review-card-side">Verso</span>
                        <span class="review-card-text" x-text="card.back"></span>
                    </span>
                </span>
            </button>
            <p class="sr-only" aria-live="polite" x-text="flipped ? `Verso: ${card.back}` : ''"></p>

            <div class="flex min-h-11 flex-wrap items-center justify-center gap-3">
                <button type="button" class="btn-px btn-sm btn-secondary" x-show="! flipped" data-sfx="pop" x-on:click="flip()">Virar cartão</button>
                <button type="button" class="btn-px btn-sm btn-secondary" x-show="flipped" x-on:click="answer(false)">Quero rever</button>
                <button type="button" class="btn-px btn-sm" x-show="flipped" x-on:click="answer(true)">Já sei</button>
            </div>
        </div>

        <div x-cloak x-show="stage === 'end'" class="grid justify-items-center gap-3 text-center">
            <p class="font-marca text-2xl font-semibold text-azul" tabindex="-1" x-ref="end" x-text="missed.length === 0 ? 'Você já sabe todos!' : `Você já sabe ${queue.length - missed.length} de ${queue.length}.`"></p>
            <div class="flex flex-wrap items-center justify-center gap-3">
                <button type="button" class="btn-px btn-sm" x-show="missed.length > 0" data-sfx="pop" x-on:click="start(missed)" x-text="missed.length === 1 ? 'Rever o que faltou' : `Rever os ${missed.length} que faltaram`"></button>
                <button type="button" class="btn-px btn-sm btn-secondary" data-sfx="pop" x-on:click="start()">Estudar todos de novo</button>
            </div>
        </div>
    </div>

    @if ($canManage)
        <div class="grid gap-2 border-t-2 border-noite/10 pt-3 text-sm" x-show="! fullscreen">
            <p class="font-semibold">{{ match ($rounds->count()) { 0 => 'Nenhum aluno terminou ainda.', 1 => '1 aluno terminou.', default => $rounds->count().' alunos terminaram.' } }}</p>

            @if ($hardest->isNotEmpty())
                <div>
                    <p class="font-semibold">O que a turma mais quer rever</p>
                    <ul class="mt-1 grid gap-1">
                        @foreach ($hardest as $position => $card)
                            <li class="wrap-anywhere" wire:key="hardest-{{ $post->id }}-{{ $position }}">{{ $card['front'] }} <span class="text-noite/80">· {{ $card['students'] === 1 ? '1 aluno' : $card['students'].' alunos' }}</span></li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($rounds->isNotEmpty())
                <button type="button" class="btn-quiet justify-self-start text-sm" wire:click="$toggle('showStudents')" aria-expanded="{{ $showStudents ? 'true' : 'false' }}">
                    {{ $showStudents ? 'Esconder nomes' : 'Ver quem terminou' }}
                </button>
                @if ($showStudents)
                    <ul class="grid gap-1">
                        @foreach ($rounds as $round)
                            <li class="wrap-anywhere" wire:key="round-{{ $post->id }}-{{ $round['userId'] }}"><span class="font-semibold">{{ $round['name'] }}</span> · {{ $round['missed'] === [] ? 'já sabe todos' : 'quer rever '.count($round['missed']).' de '.$total }}</li>
                        @endforeach
                    </ul>
                @endif
            @endif
        </div>
    @endif
</section>
