<div>
    <x-ui.page-header
        title="Dev Ranking"
        :subtitle="auth()->user()->isStudent()
            ? 'Quem mais ganhou SenaCoins na turma. Gastar na lojinha não tira ninguém do lugar.'
            : 'Você decide se cada turma vê o ranking. Ele começa desligado e dá para desligar quando quiser.'"
    />

    @if ($classroom === null)
        <div class="card">
            @if (auth()->user()->isStudent())
                <x-ui.empty title="Nenhum ranking ligado" sprite="trophy">O Dev Ranking aparece aqui quando o professor ligar na sua turma.</x-ui.empty>
            @else
                <x-ui.empty title="Nenhuma turma em andamento" sprite="trophy">Crie uma turma para usar o Dev Ranking.</x-ui.empty>
            @endif
        </div>
    @else
        <section class="card" aria-labelledby="ranking-title">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div class="min-w-0">
                    @if ($classrooms->count() > 1)
                        <label for="ranking-turma" class="mb-1 block text-sm font-semibold">Turma</label>
                        <select id="ranking-turma" class="field-input mb-3" wire:model.live="classroomId">
                            @foreach ($classrooms as $option)
                                <option value="{{ $option->id }}" wire:key="ranking-option-{{ $option->id }}">{{ $option->name }}</option>
                            @endforeach
                        </select>
                    @endif
                    <h2 id="ranking-title" class="wrap-anywhere font-marca text-2xl font-bold text-azul">{{ $classroom->name }}</h2>
                    <p class="text-sm">SenaCoins ganhos na turma</p>
                </div>

                @if ($canManage)
                    <div @class(['ranking-switch', 'ranking-switch-on' => $classroom->ranking_enabled])>
                        <p class="text-sm font-semibold" role="status">
                            {{ $classroom->ranking_enabled ? 'Ligado: a turma vê o ranking (até o '.\App\Support\ClassroomRanking::TOP.'º lugar).' : 'Desligado: só você vê.' }}
                        </p>
                        <x-ui.button
                            :variant="$classroom->ranking_enabled ? 'secondary' : 'primary'"
                            wire:click="toggleRanking"
                            wire:loading.attr="disabled"
                            wire:target="toggleRanking"
                        >{{ $classroom->ranking_enabled ? 'Desligar para a turma' : 'Ligar para a turma' }}</x-ui.button>
                    </div>
                @endif
            </div>

            @if ($rows->isEmpty())
                <x-ui.empty title="Ninguém matriculado ainda" sprite="users" />
            @else
                <ol class="ranking-list mt-5">
                    @foreach ($rows as $row)
                        @php($isMe = $row['user']->is(auth()->user()))
                        <li
                            wire:key="ranking-{{ $row['user']->id }}"
                            @class(['ranking-row', 'ranking-row-me' => $isMe, 'ranking-gold' => $row['position'] === 1, 'ranking-silver' => $row['position'] === 2, 'ranking-bronze' => $row['position'] === 3])
                        >
                            <span class="ranking-position">{{ $row['position'] }}º</span>
                            <span class="min-w-0 flex-1 wrap-anywhere font-semibold">
                                @if ($canSeeEveryone)
                                    {{ $row['user']->name }}
                                @elseif ($isMe)
                                    Você
                                @else
                                    {{ \App\Support\ClassroomDisplayName::abbreviate($row['user']->name) }}
                                @endif
                            </span>
                            <span class="ranking-coins"><x-pixel name="coin" class="w-5 shrink-0" /> {{ $row['earned'] }} SenaCoins</span>
                        </li>
                    @endforeach
                </ol>

                @if ($ownOutside)
                    <p class="ranking-row ranking-row-me mt-3">
                        <span class="ranking-position">{{ $ownOutside['position'] }}º</span>
                        <span class="min-w-0 flex-1 font-semibold">Sua posição</span>
                        <span class="ranking-coins"><x-pixel name="coin" class="w-5 shrink-0" /> {{ $ownOutside['earned'] }} SenaCoins</span>
                    </p>
                @endif
            @endif
        </section>
    @endif
</div>
