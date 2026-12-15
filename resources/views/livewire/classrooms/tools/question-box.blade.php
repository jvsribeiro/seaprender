<div class="card">
    @include('livewire.classrooms.tools.header', [
        'description' => 'A turma manda dúvidas sem mostrar o nome aos colegas e vota nas que também tem. Você responde às mais votadas primeiro.',
    ])

    <p id="box-templates-label" class="mt-4 text-sm font-semibold">Comece por um modelo</p>
    <div class="mt-2 flex flex-wrap gap-2" role="group" aria-labelledby="box-templates-label">
        @foreach ($boxTemplates as $template)
            <button
                type="button"
                class="chip"
                wire:key="box-template-{{ $loop->index }}"
                data-title="{{ $template['title'] }}"
                data-instructions="{{ $template['instructions'] }}"
                x-on:click="$wire.boxTitle = $el.dataset.title; $wire.boxInstructions = $el.dataset.instructions"
            >{{ $template['label'] }}</button>
        @endforeach
    </div>

    <form wire:submit="publishQuestionBox" class="mt-4 grid gap-3">
        <x-ui.input name="boxTitle" label="Título" placeholder="Dúvidas da aula de hoje" maxlength="160" required />
        <div>
            <label for="box-instructions" class="mb-1 block text-sm font-semibold">Orientação opcional</label>
            <textarea id="box-instructions" class="field-input" wire:model="boxInstructions" rows="2" maxlength="500" @error('boxInstructions') aria-invalid="true" aria-describedby="box-instructions-error" @enderror></textarea>
            @error('boxInstructions') <p id="box-instructions-error" class="mt-1 text-sm font-medium text-erro">{{ $message }}</p> @enderror
        </div>
        <p class="text-sm text-noite/80">A caixa não conta como atividade, porque ninguém é obrigado a ter dúvida.</p>
        <x-ui.button type="submit" class="justify-self-start" wire:loading.attr="disabled" wire:target="publishQuestionBox">Publicar caixa</x-ui.button>
    </form>
</div>
