<div class="grid grid-cols-1 gap-5">
    @error('shop')
        <p class="alert" role="alert">{{ $message }}</p>
    @enderror

    @if ($canManage)
        <section @class(['card shop-status', 'shop-status-open' => $shopOpen]) aria-labelledby="shop-status-title">
            <x-pixel name="chest" class="w-12 shrink-0" />
            <div class="min-w-0 flex-1">
                <p class="text-sm font-semibold uppercase tracking-wide text-noite/75">Resgates da lojinha</p>
                <h2 id="shop-status-title" class="font-marca text-2xl font-bold text-azul">{{ $shopOpen ? 'Liberados' : 'Fechados' }}</h2>
                <p class="mt-1 text-sm">
                    @if ($shopOpen)
                        A turma pode trocar SenaCoins por brindes agora. Feche quando a rodada de trocas terminar.
                    @else
                        A turma vê os brindes e junta SenaCoins, mas só consegue resgatar quando você liberar.
                    @endif
                </p>
            </div>
            @if ($classroom->isActive())
                @if ($shopOpen)
                    <x-ui.button variant="secondary" wire:click="setShopOpen(false)" wire:loading.attr="disabled" wire:target="setShopOpen">Fechar lojinha</x-ui.button>
                @else
                    <x-ui.button wire:click="setShopOpen(true)" wire:loading.attr="disabled" wire:target="setShopOpen">Liberar lojinha</x-ui.button>
                @endif
            @endif
        </section>
    @else
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            <x-ui.card>
                <div class="flex items-center gap-4">
                    <x-pixel name="coin" class="w-12 shrink-0" />
                    <div>
                        <p class="text-sm font-semibold uppercase tracking-wide text-noite/75">Seu saldo nesta turma</p>
                        <h2 class="font-marca text-3xl font-bold text-azul">{{ $balance }} SenaCoins</h2>
                        <p class="text-sm">
                            @if ($shopOpen)
                                A lojinha está aberta: troque seus SenaCoins por brindes.
                            @else
                                A lojinha está fechada. Junte SenaCoins: o professor avisa quando liberar os resgates.
                            @endif
                        </p>
                    </div>
                </div>
            </x-ui.card>

            <x-ui.card title="Como ganhar SenaCoins">
                @if ($earnRules === [])
                    <p class="mt-2 text-sm">O professor entrega os SenaCoins durante as aulas.</p>
                @else
                    <ul class="mt-2 grid gap-1 text-sm">
                        @foreach ($earnRules as $rule)
                            <li class="flex items-baseline justify-between gap-3" wire:key="earn-{{ $rule->value }}">
                                <span>{{ $rule->label() }}</span>
                                <span class="shrink-0 font-bold text-azul">+{{ $rulePoints[$rule->value] }}</span>
                            </li>
                        @endforeach
                    </ul>
                    <p class="mt-2 text-sm text-noite/75">O professor também pode dar SenaCoins por participação na aula.</p>
                @endif
            </x-ui.card>
        </div>
    @endif

    @if ($canManage && $classroom->isActive())
        <section class="card give-points-card" aria-labelledby="give-points-title">
            <x-pixel name="coin" class="w-10 shrink-0" />
            <div class="min-w-0 flex-1">
                <h2 id="give-points-title" class="font-marca text-xl font-semibold text-azul">Dar SenaCoins</h2>
                <p class="text-sm">Marque os alunos e clique num motivo. O botão "Dar SenaCoins" também fica no topo da turma, em todas as abas.</p>
            </div>
            <x-ui.button x-on:click="$dispatch('open-give-points')">Dar SenaCoins</x-ui.button>
        </section>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            <x-ui.card title="SenaCoins padrão">
                <p class="mt-1 text-sm">Valores que já vêm preenchidos em cada quiz, formulário e Se Pergunta novo. Em cada atividade você muda o valor e escolhe se o aluno recebe na hora ou quando você liberar. Reflexão e votação pagam estes valores na hora, uma vez por aluno. Use 0 para desligar.</p>
                <form wire:submit="saveRules" class="mt-3 grid gap-2">
                    @foreach ($ruleCases as $rule)
                        <div class="rule-row" wire:key="rule-{{ $rule->value }}">
                            <label for="rule-{{ $rule->value }}" class="min-w-0">
                                <span class="block font-semibold">{{ $rule->label() }}</span>
                                <span class="block text-sm text-noite/75">{{ $rule->hint() }}</span>
                            </label>
                            <input id="rule-{{ $rule->value }}" type="number" min="0" max="1000" inputmode="numeric" class="field-input rule-input" wire:model="rules.{{ $rule->value }}" aria-label="SenaCoins: {{ $rule->label() }}" @error('rules.'.$rule->value) aria-invalid="true" @enderror>
                        </div>
                    @endforeach
                    @error('rules.*') <p class="text-sm font-medium text-erro" role="alert">Use números de 0 a 1000 em todas as regras.</p> @enderror
                    <x-ui.button type="submit" class="mt-1 justify-self-start" wire:loading.attr="disabled" wire:target="saveRules">Salvar SenaCoins padrão</x-ui.button>
                </form>
            </x-ui.card>

            <x-ui.card title="Novo brinde">
                <p class="mt-1 text-sm">Defina o preço em SenaCoins e a quantidade disponível. O brinde aparece para a turma na hora, e o resgate depende de a lojinha estar liberada.</p>
                <form wire:submit="createReward" class="mt-3 grid gap-3">
                    <x-ui.input name="rewardTitle" label="Nome do brinde" maxlength="100" required />
                    <x-ui.input name="description" label="Descrição opcional" maxlength="500" />
                    <div class="grid grid-cols-2 gap-3">
                        <x-ui.input name="cost" label="Custo em SenaCoins" type="number" min="1" max="10000" required />
                        <x-ui.input name="stock" label="Estoque" type="number" min="1" max="1000" required />
                    </div>
                    <x-ui.button type="submit" class="justify-self-start">Adicionar brinde</x-ui.button>
                </form>
            </x-ui.card>
        </div>
    @endif

    <x-ui.card title="Brindes da turma">
        @if ($catalog->isEmpty())
            <x-ui.empty title="A lojinha ainda está vazia" sprite="chest">
                {{ $canManage ? 'Cadastre o primeiro brinde em "Novo brinde".' : 'Os brindes aparecem aqui assim que o professor cadastrar.' }}
            </x-ui.empty>
        @else
            <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($catalog as $reward)
                    <article class="grid min-w-0 content-start gap-2 border-2 border-noite/10 bg-creme/50 p-3" wire:key="reward-{{ $reward->id }}">
                        <div class="flex items-start justify-between gap-2">
                            <x-pixel name="chest" class="w-9 shrink-0" />
                            <x-ui.badge :tone="$reward->enabled && $reward->stock > 0 ? 'blue' : 'muted'">
                                {{ ! $reward->enabled ? 'Pausado' : ($reward->stock > 0 ? $reward->stock.' em estoque' : 'Esgotado') }}
                            </x-ui.badge>
                        </div>
                        <h3 class="wrap-anywhere font-marca text-lg font-semibold text-azul">{{ $reward->title }}</h3>
                        @if ($reward->description)
                            <p class="wrap-anywhere text-sm">{{ $reward->description }}</p>
                        @endif
                        <p class="font-bold text-azul">{{ $reward->cost }} SenaCoins</p>
                        @if ($classroom->isActive())
                            @if ($canManage)
                                <x-ui.button variant="secondary" class="justify-self-start" wire:click="setRewardEnabled({{ $reward->id }}, {{ $reward->enabled ? 'false' : 'true' }})" wire:loading.attr="disabled">
                                    {{ $reward->enabled ? 'Pausar brinde' : 'Reativar brinde' }}
                                </x-ui.button>
                            @elseif (! $shopOpen)
                                <p class="text-sm font-semibold">Resgate fechado por enquanto.</p>
                            @elseif ($canRedeem && $reward->stock > 0 && $balance >= $reward->cost)
                                <div>
                                    <x-ui.confirm title="Resgatar este brinde?" label="Confirmar resgate" action="redeem({{ $reward->id }})">
                                        <x-slot:trigger><x-ui.button>Resgatar</x-ui.button></x-slot:trigger>
                                        Serão usados {{ $reward->cost }} SenaCoins do seu saldo. Acompanhe a entrega em Meus resgates.
                                    </x-ui.confirm>
                                </div>
                            @elseif ($canRedeem && $reward->stock > 0)
                                <p class="text-sm">Faltam {{ $reward->cost - $balance }} SenaCoins.</p>
                                <progress class="h-2 w-full accent-azul" value="{{ max(0, $balance) }}" max="{{ $reward->cost }}" aria-label="Seu progresso para {{ $reward->title }}"></progress>
                            @endif
                        @endif
                    </article>
                @endforeach
            </div>
            <div class="mt-4">{{ $catalog->links('components.ui.pagination') }}</div>
        @endif
    </x-ui.card>

    <x-ui.card :title="$canManage ? 'Solicitações de resgate' : 'Meus resgates'">
        <ul class="mt-2 divide-y divide-noite/10">
            @forelse ($redemptions as $redemption)
                <li class="flex flex-wrap items-center justify-between gap-3 py-3" wire:key="redemption-{{ $redemption->id }}">
                    <div class="min-w-0">
                        <p class="wrap-anywhere font-semibold text-azul">{{ $redemption->title }}</p>
                        <p class="text-sm">{{ $redemption->cost }} SenaCoins @if ($canManage) · {{ $redemption->name ?? 'Conta excluída' }} @endif</p>
                    </div>
                    <x-ui.badge :tone="$redemption->status === 'pending' ? 'blue' : 'muted'">
                        {{ match ($redemption->status) { 'delivered' => 'Entregue', 'cancelled' => 'Cancelado', default => 'Aguardando entrega' } }}
                    </x-ui.badge>
                    @if ($canManage && $redemption->status === 'pending')
                        <div class="flex flex-wrap gap-2">
                            <x-ui.button wire:click="settle({{ $redemption->id }}, true)" wire:loading.attr="disabled">Marcar entregue</x-ui.button>
                            <x-ui.confirm title="Cancelar este resgate?" label="Cancelar resgate" action="settle({{ $redemption->id }}, false)">
                                <x-slot:trigger><x-ui.button variant="secondary">Cancelar</x-ui.button></x-slot:trigger>
                                O brinde volta ao estoque e os SenaCoins voltam ao saldo do aluno.
                            </x-ui.confirm>
                        </div>
                    @endif
                </li>
            @empty
                <li class="py-3 text-sm">Nenhum resgate registrado.</li>
            @endforelse
        </ul>
        {{ $redemptions->links('components.ui.pagination') }}
    </x-ui.card>

    @unless ($canManage)
        <x-ui.card title="Movimentações recentes">
            <ul class="mt-2 divide-y divide-noite/10">
                @forelse ($entries as $entry)
                    <li class="flex items-center justify-between gap-3 py-2 text-sm" wire:key="point-entry-{{ $entry->id }}">
                        <span class="min-w-0 wrap-anywhere">{{ $entry->reason }}</span>
                        <span class="shrink-0 font-bold text-azul">{{ $entry->amount > 0 ? '+' : '' }}{{ $entry->amount }} SenaCoins</span>
                    </li>
                @empty
                    <li class="py-3 text-sm">Nenhuma movimentação registrada.</li>
                @endforelse
            </ul>
        </x-ui.card>
    @endunless
</div>
