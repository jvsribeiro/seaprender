<div class="mt-4 grid grid-cols-1 gap-4">
    @error('classroom')
        <p class="alert" role="alert">{{ $message }}</p>
    @enderror

    @if ($aiAvailable)
        <div class="ai-file-box grid grid-cols-1 gap-3 sm:grid-cols-[minmax(0,1fr)_9rem]">
            <p class="sm:col-span-2">
                <span class="block font-marca text-lg font-semibold text-azul"><span aria-hidden="true">✨</span> Rascunho com IA</span>
                <span class="block text-sm">Fale sobre o assunto ou mande o arquivo da aula. Os cartões aparecem abaixo para você revisar.</span>
            </p>
            <div>
                <label for="deckSubject" class="mb-1 block text-sm font-semibold">Assunto</label>
                <textarea id="deckSubject" rows="2" maxlength="1000" class="field-input" wire:model="deckSubject" placeholder="Ex.: tags de texto do HTML, nível iniciante" @error('deckSubject') aria-invalid="true" aria-describedby="deckSubject-erro" @enderror></textarea>
                @error('deckSubject')
                    <p id="deckSubject-erro" class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <label for="deckSize" class="mb-1 block text-sm font-semibold">Quantidade</label>
                <select id="deckSize" class="field-input" wire:model="deckSize">
                    @foreach ([5, 8, 10, 15, 20] as $amount)
                        <option value="{{ $amount }}" wire:key="deck-size-{{ $amount }}">{{ $amount }}</option>
                    @endforeach
                </select>
                @error('deckSize')
                    <p class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p>
                @enderror
            </div>
            <div class="sm:col-span-2">
                <label for="deckFile" class="mb-1 block text-sm font-semibold">Arquivo da aula (opcional)</label>
                <input id="deckFile" type="file" class="field-input" accept=".pdf,.docx,.pptx,.txt,.md" wire:model="deckFile" aria-describedby="deckFile-ajuda">
                <p wire:loading wire:target="deckFile" class="mt-1 text-sm font-semibold" role="status">Enviando arquivo…</p>
                @if ($deckFile)
                    <p class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm" role="status">
                        <span class="min-w-0 wrap-anywhere">A IA vai ler <strong>{{ $deckFile->getClientOriginalName() }}</strong>.</span>
                        <button type="button" class="btn-quiet text-sm text-erro" wire:click="removeDeckFile" x-on:click="document.getElementById('deckFile').value = ''">Tirar arquivo</button>
                    </p>
                @endif
                @error('deckFile')
                    <p class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p>
                @enderror
                <p id="deckFile-ajuda" class="mt-1 text-sm text-noite/70">PDF, Word (.docx), PowerPoint (.pptx) ou texto, até {{ \App\Support\UploadLimit::label(\App\Support\Ai\LessonMaterial::MAX_KILOBYTES) }}. Só a IA lê este arquivo.</p>
            </div>
            <div class="sm:col-span-2">
                <button type="button" class="ai-button" wire:click="draftCards" wire:loading.attr="disabled" wire:target="deckFile,draftCards">
                    <span wire:loading.remove wire:target="draftCards"><span aria-hidden="true">✨</span> Escrever cartões com IA</span>
                    <span wire:loading wire:target="draftCards">Escrevendo os cartões…</span>
                </button>
                @error('deckDraft')
                    <p class="mt-2 text-sm font-medium text-erro" role="alert">{{ $message }}</p>
                @enderror
            </div>
        </div>
    @endif

    <form wire:submit="publish" class="grid grid-cols-1 gap-3">
        <x-ui.input name="deckTitle" label="Título" placeholder="Revisão de HTML" maxlength="160" required />

        @foreach ($cards as $index => $card)
            <fieldset class="deck-row" wire:key="deck-card-{{ $index }}">
                <legend class="sr-only">Cartão {{ $index + 1 }}</legend>
                <div class="flex items-center justify-between gap-3 sm:col-span-2">
                    <p class="font-semibold text-azul" aria-hidden="true">Cartão {{ $index + 1 }}</p>
                    @if (count($cards) > \App\Livewire\Classrooms\ReviewCardsEditor::MIN_CARDS)
                        <button type="button" class="btn-quiet text-sm text-erro" wire:click="removeCard({{ $index }})">Tirar<span class="sr-only"> cartão {{ $index + 1 }}</span></button>
                    @endif
                </div>
                @foreach (['front' => ['Frente', 200, 'O que faz a tag <a>?'], 'back' => ['Verso', 400, 'Cria um link para outra página.']] as $side => [$label, $limit, $example])
                    <div wire:key="deck-card-{{ $index }}-{{ $side }}">
                        <label for="cartao-{{ $index }}-{{ $side }}" class="mb-1 block text-sm font-semibold">{{ $label }}</label>
                        <textarea id="cartao-{{ $index }}-{{ $side }}" rows="2" maxlength="{{ $limit }}" class="field-input" wire:model="cards.{{ $index }}.{{ $side }}" @if ($index === 0) placeholder="{{ $example }}" @endif @error("cards.{$index}.{$side}") aria-invalid="true" aria-describedby="cartao-{{ $index }}-{{ $side }}-erro" @enderror></textarea>
                        @error("cards.{$index}.{$side}")
                            <p id="cartao-{{ $index }}-{{ $side }}-erro" class="mt-1 text-sm font-medium text-erro">{{ $message }}</p>
                        @enderror
                    </div>
                @endforeach
            </fieldset>
        @endforeach

        @error('cards')
            <p class="text-sm font-medium text-erro" role="alert">{{ $message }}</p>
        @enderror

        @if (count($cards) < \App\Livewire\Classrooms\ReviewCardsEditor::MAX_CARDS)
            <div><button type="button" class="btn-quiet text-sm text-azul" wire:click="addCard">Adicionar cartão</button></div>
        @endif

        @include('livewire.classrooms.tools.counts', ['model' => 'deckCounts'])
        <x-ui.button type="submit" class="justify-self-start" wire:loading.attr="disabled" wire:target="publish,draftCards">Publicar cartões</x-ui.button>
    </form>
</div>
