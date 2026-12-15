<div class="card">
    @include('livewire.classrooms.tools.header', [
        'description' => 'Abra no mural um espaço privado para cada aluno dizer o que gostou, sugerir melhorias e resumir o que aprendeu.',
    ])

    <p id="reflection-templates-label" class="mt-4 text-sm font-semibold">Comece por um modelo</p>
    <div class="mt-2 flex flex-wrap gap-2" role="group" aria-labelledby="reflection-templates-label">
        @foreach ($reflectionTemplates as $template)
            <button
                type="button"
                class="chip"
                wire:key="reflection-template-{{ $loop->index }}"
                data-title="{{ $template['title'] }}"
                data-instructions="{{ $template['instructions'] }}"
                x-on:click="$wire.reflectionTitle = $el.dataset.title; $wire.reflectionInstructions = $el.dataset.instructions"
            >{{ $template['label'] }}</button>
        @endforeach
    </div>

    <form wire:submit="publishReflection" class="mt-4 grid gap-3">
        <x-ui.input name="reflectionTitle" label="Título da reflexão" placeholder="O que ficou da aula de hoje?" maxlength="160" required />
        <div>
            <label for="reflection-instructions" class="mb-1 block text-sm font-semibold">Orientação opcional</label>
            <textarea id="reflection-instructions" class="field-input" wire:model="reflectionInstructions" rows="3" maxlength="500" @error('reflectionInstructions') aria-invalid="true" aria-describedby="reflection-instructions-error" @enderror></textarea>
            @error('reflectionInstructions') <p id="reflection-instructions-error" class="mt-1 text-sm font-medium text-erro">{{ $message }}</p> @enderror
        </div>
        @include('livewire.classrooms.tools.counts', ['model' => 'reflectionCounts'])
        <x-ui.button type="submit" class="justify-self-start" wire:loading.attr="disabled" wire:target="publishReflection">Publicar reflexão</x-ui.button>
    </form>
</div>
