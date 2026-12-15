{{-- State of a post that takes answers, and the control that closes it. $what names it in the buttons. --}}
<div class="flex flex-wrap items-center justify-between gap-2">
    <x-ui.badge :tone="$post->closed_at || ! $post->classroom->isActive() ? 'muted' : 'blue'">
        {{ $post->closed_at ? 'Encerrada' : ($post->classroom->isActive() ? 'Aberta para a turma' : 'Pausada') }}
    </x-ui.badge>

    @if ($canManage)
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
            @if ($post->closed_at === null && $post->classroom->isActive())
                <x-ui.confirm :title="$question" label="Encerrar" action="close">
                    <x-slot:trigger>
                        <button type="button" class="btn-quiet text-sm">Encerrar {{ $what }}</button>
                    </x-slot:trigger>
                    {{ $consequence }}
                </x-ui.confirm>
            @endif
            @if ($stage ?? false)
                <button type="button" class="chip" aria-pressed="false" x-bind:aria-pressed="fullscreen" x-on:click="toggleFullscreen()">
                    <span x-text="fullscreen ? 'Sair da tela cheia' : 'Tela cheia'">Tela cheia</span>
                </button>
            @endif
        </div>
    @endif
</div>
