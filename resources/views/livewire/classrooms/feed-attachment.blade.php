{{-- File of a new post. With the AI connected, the teacher can also ask for a draft of the post from it. --}}
<div @class(['sm:col-span-2', 'ai-file-box' => $fileFirst])>
    @if ($fileFirst)
        <p class="font-marca text-lg font-semibold text-azul"><span aria-hidden="true">✨</span> Post com IA a partir de um arquivo</p>
        <p class="mb-3 text-sm">Escolha o material da aula. A IA escreve o título e o texto, você revisa e clica em Publicar. O arquivo vai junto na publicação.</p>
    @endif
    <label for="attachment" class="mb-1 block text-sm font-semibold">{{ $fileFirst ? 'Arquivo da aula' : ($type === 'slide' ? 'Arquivo' : 'Arquivo (opcional)') }}</label>
    <input id="attachment" type="file" class="field-input" accept=".pdf,.ppt,.pptx,.doc,.docx,.xls,.xlsx,.txt,.png,.jpg,.jpeg,.zip" wire:model="attachment">
    <p wire:loading wire:target="attachment" class="mt-1 text-sm">Enviando arquivo…</p>
    @if ($attachment)
        <p class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm" role="status">
            <span class="min-w-0 wrap-anywhere"><strong>{{ $attachment->getClientOriginalName() }}</strong> vai junto na publicação.</span>
            <button type="button" class="btn-quiet text-sm text-erro" wire:click="$set('attachment', null)" x-on:click="document.getElementById('attachment').value = ''">Tirar arquivo</button>
        </p>
    @endif
    @error('attachment')
        <p class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p>
    @else
        <p class="mt-1 text-sm text-noite/70">PDF, PowerPoint, Word, Excel, imagem ou ZIP, até {{ \App\Support\UploadLimit::label(\App\Livewire\Classrooms\Feed::MAX_ATTACHMENT_KILOBYTES) }}.</p>
    @enderror
    @if ($aiAvailable && ! $tipWithAi)
        <div class="ai-file-draft">
            <label for="aiPostPrompt" class="sr-only">O que a IA deve destacar (opcional)</label>
            <input id="aiPostPrompt" type="text" maxlength="500" class="field-input min-w-0 flex-1 basis-60" wire:model="aiPostPrompt" placeholder="O que destacar (opcional). Ex.: estudar para a prova">
            <button type="button" class="ai-button" wire:click="draftFromFile" wire:loading.attr="disabled" wire:target="attachment,draftFromFile">
                <span wire:loading.remove wire:target="draftFromFile"><span aria-hidden="true">✨</span> Escrever o post com IA</span>
                <span wire:loading wire:target="draftFromFile">Lendo o arquivo…</span>
            </button>
        </div>
        @error('aiPostPrompt')
            <p class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p>
        @else
            <p class="mt-1 text-sm text-noite/70">A IA lê PDF, Word (.docx), PowerPoint (.pptx) ou texto. Ela só recebe o arquivo e o seu pedido, nunca dados dos alunos.</p>
        @enderror
    @endif
</div>
