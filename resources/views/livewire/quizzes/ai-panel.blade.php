<section class="card ai-panel" aria-labelledby="ai-panel-title">
    <div class="flex items-start gap-3">
        <x-pixel name="star" class="w-9 shrink-0" />
        <div class="min-w-0">
            <h2 id="ai-panel-title" class="font-marca text-lg font-semibold text-azul">Gerar perguntas com IA</h2>
            <p class="mt-1 text-sm">Descreva o assunto ou envie o arquivo que você usou na aula. As perguntas aparecem logo abaixo para você revisar, trocar e só então salvar.</p>
        </div>
    </div>

    @if ($aiAvailable)
        <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-[minmax(0,1fr)_9rem]">
            <div>
                <label for="aiPrompt" class="mb-1 block text-sm font-semibold">Assunto ou pedido</label>
                <textarea id="aiPrompt" rows="2" maxlength="1000" class="field-input" wire:model="aiPrompt" placeholder="Ex.: links e imagens em HTML, nível iniciante" @error('aiPrompt') aria-invalid="true" aria-describedby="aiPrompt-erro" @enderror></textarea>
                @error('aiPrompt') <p id="aiPrompt-erro" class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="aiCount" class="mb-1 block text-sm font-semibold">Perguntas</label>
                <select id="aiCount" class="field-input" wire:model="aiCount">
                    @foreach ([3, 5, 8, 10, 15] as $amount)
                        <option value="{{ $amount }}" wire:key="ai-count-{{ $amount }}">{{ $amount }}</option>
                    @endforeach
                </select>
                @error('aiCount') <p class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p> @enderror
            </div>
            <div class="sm:col-span-2">
                <label for="aiFile" class="mb-1 block text-sm font-semibold">Arquivo da aula (opcional)</label>
                <input id="aiFile" type="file" class="field-input" accept=".pdf,.txt,.md,.docx,.pptx" wire:model="aiFile">
                <p wire:loading wire:target="aiFile" class="mt-1 text-sm">Enviando arquivo…</p>
                @error('aiFile')
                    <p class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p>
                @else
                    <p class="mt-1 text-sm text-noite/70">PDF, Word, PowerPoint ou texto, até 10 MB. O arquivo é lido para gerar as perguntas e não fica guardado.</p>
                @enderror
            </div>
        </div>
        <div class="mt-3 flex flex-wrap items-center gap-3">
            <x-ui.button variant="secondary" wire:click="generateWithAi" wire:loading.attr="disabled" wire:target="generateWithAi,aiFile">
                <span wire:loading.remove wire:target="generateWithAi">Gerar perguntas</span>
                <span wire:loading wire:target="generateWithAi">Gerando…</span>
            </x-ui.button>
            <p wire:loading wire:target="generateWithAi" class="text-sm font-semibold" role="status">A IA está escrevendo. Isso leva alguns segundos.</p>
        </div>
    @else
        <p class="mt-2 text-sm">A IA ainda não foi conectada. Quando for, as perguntas geradas chegam aqui para você revisar antes de publicar.</p>
    @endif
</section>
