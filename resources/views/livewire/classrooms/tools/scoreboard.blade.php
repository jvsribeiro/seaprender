{{-- Client only: the scores are kept in this browser, one board per classroom. --}}
<div class="card tool-stage" wire:ignore x-data="teamScoreboard({{ $classroom->id }})" x-on:fullscreenchange.window="syncFullscreen()">
    @include('livewire.classrooms.tools.header', [
        'description' => 'Conte os pontos de 2 a 6 equipes durante um jogo. O placar fica salvo neste navegador.',
        'stage' => true,
    ])

    <ul class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
        <template x-for="(team, index) in teams" x-bind:key="index">
            <li class="tool-team" x-bind:class="{ 'tool-team-leading': leads(team) }">
                <label class="sr-only" x-bind:for="'team-name-' + index" x-text="'Nome da equipe ' + (index + 1)"></label>
                <input class="field-input text-center font-marca font-semibold" type="text" maxlength="24" x-bind:id="'team-name-' + index" x-model="team.name">
                <p class="tool-team-score" aria-live="polite" x-text="team.score"></p>
                <div class="flex flex-wrap justify-center gap-2">
                    <button type="button" class="tool-step" x-bind:aria-label="'Tirar 1 ponto de ' + (team.name || 'equipe ' + (index + 1))" x-on:click="change(index, -1)">−1</button>
                    <button type="button" class="tool-step tool-step-up" x-bind:aria-label="'Dar 1 ponto para ' + (team.name || 'equipe ' + (index + 1))" x-on:click="change(index, 1)">+1</button>
                    <button type="button" class="tool-step tool-step-up" x-bind:aria-label="'Dar 5 pontos para ' + (team.name || 'equipe ' + (index + 1))" x-on:click="change(index, 5)">+5</button>
                </div>
                <button type="button" class="btn-quiet justify-self-center text-sm" x-show="teams.length > minTeams && !fullscreen" x-on:click="remove(index)">Remover equipe</button>
            </li>
        </template>
    </ul>

    <div class="mt-4 flex flex-wrap items-center gap-2" x-show="!fullscreen">
        <button type="button" class="btn-px btn-sm btn-secondary" x-show="teams.length < maxTeams" x-on:click="add()">Adicionar equipe</button>
        <button type="button" class="btn-px btn-sm btn-secondary" x-show="!confirmingReset" x-on:click="confirmingReset = true; $nextTick(() => $refs.confirmReset.focus())">Zerar placar</button>
        <span class="flex flex-wrap items-center gap-2" x-cloak x-show="confirmingReset">
            <span class="text-sm font-semibold">Zerar os pontos de todas as equipes?</span>
            <button type="button" class="btn-px btn-sm" x-ref="confirmReset" x-on:click="reset()">Sim, zerar</button>
            <button type="button" class="btn-px btn-sm btn-secondary" x-on:click="confirmingReset = false">Cancelar</button>
        </span>
    </div>
</div>
