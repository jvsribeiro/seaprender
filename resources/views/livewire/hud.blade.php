<div class="hud" wire:poll.10s.visible="checkNotices">
    @if ($isStudent)
        <div class="hud-menu" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape="if (open) { open = false; $el.querySelector('button').focus() }">
            <button type="button" class="hud-chip" data-total="{{ $total }}" x-data="pointsChip" x-on:click="open = ! open" x-bind:aria-expanded="open ? 'true' : 'false'" aria-expanded="false">
                <x-pixel name="coin" class="w-5 shrink-0" />
                <span class="hud-chip-value">{{ $total }}</span>
                <span class="hud-chip-label">{{ $total === 1 ? 'SenaCoin' : 'SenaCoins' }}</span>
                <span class="sr-only">. Ver seus SenaCoins e a lojinha</span>
                <span class="hud-gain" x-show="gain > 0" x-cloak aria-hidden="true">+<span x-text="gain"></span></span>
            </button>
            <div class="hud-panel" x-show="open" x-cloak x-transition.opacity.duration.100ms>
                <p class="hud-panel-title">Seus SenaCoins</p>
                @if ($recent > 0)
                    <p class="text-sm font-semibold text-azul">+{{ $recent }} nos últimos {{ \App\Support\StudentPoints::RECENT_DAYS }} dias</p>
                @endif
                <ul class="mt-2 grid gap-1">
                    @forelse ($balances as $row)
                        <li wire:key="hud-balance-{{ $row['classroom']->id }}">
                            <a class="hud-row" href="{{ route('classrooms.show', [$row['classroom'], 'aba' => 'loja']) }}" wire:navigate>
                                <span class="min-w-0 flex-1 truncate font-semibold">{{ $row['classroom']->name }}</span>
                                <span class="font-marca text-lg font-bold tabular-nums">{{ $row['balance'] }}</span>
                                <span class="text-sm font-semibold text-azul">Lojinha<span aria-hidden="true"> →</span></span>
                            </a>
                        </li>
                    @empty
                        <li class="text-sm">Entre numa turma para começar a juntar SenaCoins.</li>
                    @endforelse
                </ul>
                <a class="btn-quiet mt-2 inline-block text-sm" href="{{ route('account.points') }}" wire:navigate>Ver meus SenaCoins</a>
            </div>
        </div>
    @endif

    <div class="hud-menu" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape="if (open) { open = false; $el.querySelector('button').focus() }">
        <button type="button" class="hud-bell" data-sfx="blip" x-on:click="open = ! open" x-bind:aria-expanded="open ? 'true' : 'false'" aria-expanded="false">
            <x-pixel name="bell" class="w-5" on-light />
            @if ($unread > 0)
                <span class="hud-badge" aria-hidden="true">{{ $unread > 9 ? '9+' : $unread }}</span>
            @endif
            <span class="sr-only">Avisos{{ $unread > 0 ? ': '.$unread.($unread === 1 ? ' novo' : ' novos') : '' }}</span>
        </button>
        <div class="hud-panel hud-panel-wide" x-show="open" x-cloak x-transition.opacity.duration.100ms>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="hud-panel-title">Avisos</p>
                @if ($unread > 0)
                    <button type="button" class="btn-quiet text-sm" wire:click="markAllRead">Marcar todos como lidos</button>
                @endif
            </div>
            @if ($notices->isEmpty())
                <p class="mt-2 text-sm">Nenhum aviso por enquanto. {{ $isStudent ? 'SenaCoins novos e atividades das turmas aparecem aqui.' : 'Pedidos de resgate da lojinha aparecem aqui.' }}</p>
            @else
                <ul class="mt-2 grid gap-1">
                    @foreach ($notices as $notice)
                        @php($icon = \App\Support\PixelArt::has((string) ($notice->data['icon'] ?? '')) ? $notice->data['icon'] : 'star')
                        <li wire:key="notice-{{ $notice->id }}">
                            <button type="button" @class(['hud-notice', 'is-unread' => $notice->read_at === null]) wire:click="openNotice('{{ $notice->id }}')" x-on:click="open = false">
                                <x-pixel :name="$icon" class="mt-0.5 w-6 shrink-0" on-light />
                                <span class="min-w-0 flex-1">
                                    <span class="block font-semibold">{{ $notice->data['title'] ?? '' }}</span>
                                    <span class="block text-sm wrap-anywhere">{{ $notice->data['body'] ?? '' }}</span>
                                    <span class="block text-xs text-noite/70">{{ $notice->data['classroom'] ?? '' }} · {{ $notice->created_at->diffForHumans() }}</span>
                                </span>
                                @if ($notice->read_at === null)
                                    <span class="hud-dot" aria-hidden="true"></span>
                                    <span class="sr-only">Novo.</span>
                                @endif
                            </button>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
</div>
