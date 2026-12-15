<div class="my-2" x-data>
    <button type="button" class="-mx-1 block w-[calc(100%+0.5rem)] cursor-pointer px-1 py-1 text-left hover:bg-white/10" aria-haspopup="dialog" x-on:click="$refs.dialog.showModal()" wire:click="open">
        <span class="flex flex-wrap items-baseline justify-between gap-x-2 text-xs font-semibold">
            <span class="underline decoration-white/60 underline-offset-2">Atividades feitas</span>
            <span>{{ $progress['completed'] }} de {{ $progress['total'] }}</span>
        </span>
        <progress class="mt-1 block h-2 w-full accent-pessego" value="{{ $progress['completed'] }}" max="{{ max(1, $progress['total']) }}" aria-hidden="true"></progress>
        <span class="sr-only">. Ver as atividades feitas e as que faltam</span>
    </button>

    {{-- wire:ignore.self keeps the dialog open while the list arrives from the server. On the mural, a link to a post stays on the same page, so the click has to close the dialog. --}}
    <dialog x-ref="dialog" class="modal modal-wide" aria-labelledby="minhas-atividades-titulo" closedby="any" wire:ignore.self x-on:click="$event.target.closest('a') && $el.close()">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0 flex-1 basis-56">
                <h2 id="minhas-atividades-titulo" class="font-marca text-xl font-semibold text-azul">Atividades feitas</h2>
                <p class="mt-1 text-sm text-noite/80">Tudo o que os professores pediram para fazer em todas as suas turmas.</p>
            </div>
            <x-ui.button variant="secondary" x-on:click="$refs.dialog.close()">Fechar</x-ui.button>
        </div>

        @if ($lists === null)
            <p class="mt-4 text-sm" role="status">Carregando as suas atividades…</p>
        @elseif ($lists['total'] === 0)
            <x-ui.empty title="Nenhuma atividade por enquanto">Quando o professor publicar um quiz, um formulário ou outra atividade no mural, ela aparece aqui.</x-ui.empty>
        @else
            <p class="mt-4 font-semibold">Você fez {{ $lists['done']->count() }} de {{ $lists['total'] }}.</p>

            <h3 class="mt-4 font-semibold">O que falta fazer ({{ $lists['pending']->count() }})</h3>
            @if ($lists['pending']->isEmpty())
                <p class="mt-1 text-sm text-noite/80">Nenhuma atividade aberta espera por você agora.</p>
            @else
                <ul class="divide-y-2 divide-noite/10">
                    @foreach ($lists['pending'] as $activity)
                        <li class="flex flex-wrap items-center justify-between gap-3 py-3" wire:key="pendente-{{ $activity['key'] }}">
                            <div class="min-w-0 flex-1 basis-56">
                                <x-ui.badge tone="muted">{{ $activity['kindLabel'] }}</x-ui.badge>
                                <p class="mt-1 wrap-anywhere font-semibold">{{ $activity['title'] }}</p>
                                <p class="text-sm text-noite/80">
                                    {{ $activity['classroom'] }}
                                    @if ($activity['due_on'])
                                        <span aria-hidden="true">·</span> <span class="font-semibold">Entrega até {{ $activity['due_on']->format('d/m/Y') }}</span>
                                    @endif
                                </p>
                            </div>
                            <a href="{{ $activity['url'] }}" class="btn-px btn-sm">{{ $activity['action'] }}<span class="sr-only">: {{ $activity['title'] }}</span></a>
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($lists['missed']->isNotEmpty())
                <div class="mt-4 border-t-2 border-noite/10 pt-3">
                    <h3 class="font-semibold">Encerradas sem a sua resposta ({{ $lists['missed']->count() }})</h3>
                    <p class="text-sm text-noite/80">Estas atividades já foram fechadas e não recebem mais respostas.</p>
                    <ul class="mt-2 grid gap-1 text-sm">
                        @foreach ($lists['missed'] as $activity)
                            <li class="wrap-anywhere" wire:key="encerrada-{{ $activity['key'] }}"><span class="font-semibold">{{ $activity['kindLabel'] }}:</span> {{ $activity['title'] }} <span class="text-noite/70">· {{ $activity['classroom'] }}</span></li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="mt-4 border-t-2 border-noite/10 pt-3">
                <h3 class="font-semibold">Já feito ({{ $lists['done']->count() }})</h3>
                @if ($lists['done']->isEmpty())
                    <p class="mt-1 text-sm text-noite/80">Cada atividade que você concluir aparece aqui, com a data.</p>
                @else
                    <ul class="divide-y-2 divide-noite/10">
                        @foreach ($lists['done'] as $activity)
                            <li class="flex flex-wrap items-center justify-between gap-3 py-3" wire:key="feita-{{ $activity['key'] }}">
                                <div class="min-w-0 flex-1 basis-56">
                                    <x-ui.badge tone="muted">{{ $activity['kindLabel'] }}</x-ui.badge>
                                    <p class="mt-1 wrap-anywhere font-semibold">{{ $activity['title'] }}</p>
                                    <p class="text-sm">
                                        {{ $activity['classroom'] }}
                                        @if ($activity['at'])
                                            <span aria-hidden="true">·</span> Feito em <time datetime="{{ $activity['at']->toIso8601String() }}">{{ $activity['at']->format('d/m/Y') }}</time>
                                        @endif
                                        @if ($activity['detail'])
                                            <span aria-hidden="true">·</span> {{ $activity['detail'] }}
                                        @endif
                                    </p>
                                </div>
                                <a href="{{ $activity['url'] }}" class="btn-quiet text-sm text-azul">Rever<span class="sr-only">: {{ $activity['title'] }}</span></a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endif
    </dialog>
</div>
