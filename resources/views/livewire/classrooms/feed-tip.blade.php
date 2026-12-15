{{-- Study tip written with AI: the teacher talks about the subject, hands the lesson file, or does both. --}}
<div class="ai-file-box grid grid-cols-1 gap-4 sm:col-span-2">
    <div>
        <p class="font-marca text-lg font-semibold text-azul"><span aria-hidden="true">✨</span> Dica da matéria com IA</p>
        <p class="text-sm">Fale sobre o assunto, mande o arquivo da aula ou faça os dois. A IA escreve a dica, você revisa e clica em Publicar.</p>
    </div>

    <div>
        <label for="tipSubject" class="mb-1 block text-sm font-semibold">Sobre o que é a dica?</label>
        <textarea id="tipSubject" rows="3" maxlength="1000" class="field-input" wire:model="tipSubject" placeholder="Ex.: a turma confunde link interno com link externo. Explicar a diferença com um exemplo simples." @error('tipSubject') aria-invalid="true" aria-describedby="tipSubject-erro" @enderror></textarea>
        @error('tipSubject')
            <p id="tipSubject-erro" class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p>
        @enderror
    </div>

    <div>
        <label for="tipFile" class="mb-1 block text-sm font-semibold">Arquivo da aula (opcional)</label>
        <input id="tipFile" type="file" class="field-input" accept=".pdf,.docx,.pptx,.txt,.md" wire:model="tipFile" aria-describedby="tipFile-ajuda">
        <p wire:loading wire:target="tipFile" class="mt-1 text-sm font-semibold" role="status">Enviando arquivo…</p>
        @if ($tipFile)
            <p class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm" role="status">
                <span class="min-w-0 wrap-anywhere">A IA vai ler <strong>{{ $tipFile->getClientOriginalName() }}</strong>.</span>
                <button type="button" class="btn-quiet text-sm text-erro" wire:click="removeTipFile" x-on:click="document.getElementById('tipFile').value = ''">Tirar arquivo</button>
            </p>
        @endif
        @error('tipFile')
            <p class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p>
        @enderror
        <p id="tipFile-ajuda" class="mt-1 text-sm text-noite/70">PDF, Word (.docx), PowerPoint (.pptx) ou texto, até {{ \App\Support\UploadLimit::label(\App\Support\Ai\LessonMaterial::MAX_KILOBYTES) }}. Só a IA lê este arquivo. Para a turma receber também, escolha em Arquivo, mais abaixo.</p>
    </div>

    <div>
        <button type="button" class="ai-button" wire:click="draftTip" wire:loading.attr="disabled" wire:target="tipFile,draftTip">
            <span wire:loading.remove wire:target="draftTip"><span aria-hidden="true">✨</span> Escrever a dica com IA</span>
            <span wire:loading wire:target="draftTip">Escrevendo a dica…</span>
        </button>
        @error('tip')
            <p class="mt-2 text-sm font-medium text-erro" role="alert">{{ $message }}</p>
        @enderror
        <p class="mt-2 text-sm text-noite/70">A IA só recebe o que você escreveu e o arquivo, nunca dados dos alunos.</p>
    </div>
</div>
