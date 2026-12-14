{{-- Client only: the items and the result never leave the browser, so Livewire leaves this panel alone. --}}
<div class="card tool-stage" wire:ignore x-data="freeWheel({{ $classroom->id }})" x-on:fullscreenchange.window="syncFullscreen()">
    @include('livewire.classrooms.tools.header', [
        'description' => 'Escreva temas, desafios ou prêmios e gire. A lista fica só neste navegador.',
        'stage' => true,
    ])

    <div class="mt-4 grid grid-cols-1 items-center gap-5 lg:grid-cols-2">
        <div class="tool-wheel">
            <span class="tool-wheel-pointer" aria-hidden="true"></span>
            <canvas class="tool-wheel-canvas" x-ref="canvas" role="img" aria-label="Roleta com os itens da lista"></canvas>
        </div>

        <div class="grid min-w-0 gap-3">
            <div x-show="!fullscreen">
                <label for="free-wheel-items" class="mb-1 block text-sm font-semibold">Itens, um por linha (de 2 a 24)</label>
                <textarea
                    id="free-wheel-items"
                    class="field-input"
                    rows="6"
                    placeholder="Frações&#10;Porcentagem&#10;Regra de três"
                    aria-describedby="free-wheel-count"
                    x-model="text"
                    x-bind:disabled="spinning"
                ></textarea>
                <p id="free-wheel-count" class="mt-1 text-sm">
                    <span x-text="items.length">0</span> de 24 itens.
                    <span x-cloak x-show="ignored > 0">Os itens depois do 24º ficam fora da roleta.</span>
                    <span x-show="items.length < 2">Escreva pelo menos 2 para girar.</span>
                </p>
                <button type="button" class="btn-quiet mt-1 text-sm" x-show="text.trim() === ''" x-on:click="useExample()">Preencher com um exemplo</button>
            </div>

            <p class="font-marca text-xl font-semibold text-azul" x-cloak x-show="spinning">Girando…</p>

            <div role="status">
                <div class="tool-result" x-cloak x-show="result !== '' && !spinning">
                    <p class="text-sm font-semibold">Saiu</p>
                    <p class="wrap-anywhere font-marca text-4xl font-bold text-azul" x-text="result"></p>
                </div>
            </div>

            <div class="flex flex-wrap gap-2">
                <button type="button" class="btn-px btn-sm" x-on:click="spin()" x-bind:disabled="spinning || items.length < 2" x-text="result === '' ? 'Girar roleta' : 'Girar de novo'">Girar roleta</button>
                <button type="button" class="btn-px btn-sm btn-secondary" x-cloak x-show="result !== '' && !spinning" x-on:click="removeResult()">Tirar da roleta</button>
            </div>
        </div>
    </div>
</div>
