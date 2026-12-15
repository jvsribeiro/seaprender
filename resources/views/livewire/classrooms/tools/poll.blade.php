<div class="card">
    @include('livewire.classrooms.tools.header', [
        'description' => 'Publique uma pergunta no mural e acompanhe os totais enquanto os alunos votam.',
    ])

    <p id="poll-templates-label" class="mt-4 text-sm font-semibold">Comece por um modelo</p>
    <div class="mt-2 flex flex-wrap gap-2" role="group" aria-labelledby="poll-templates-label">
        @foreach ($pollTemplates as $template)
            {{-- Fills the fields in the browser. The teacher can still edit before publishing. --}}
            <button
                type="button"
                class="chip"
                wire:key="poll-template-{{ $loop->index }}"
                data-question="{{ $template['question'] }}"
                data-options="{{ json_encode($template['options']) }}"
                x-on:click="$wire.pollQuestion = $el.dataset.question; $wire.pollOptions = JSON.parse($el.dataset.options).join('\n')"
            >{{ $template['label'] }}</button>
        @endforeach
    </div>

    <form wire:submit="publishPoll" class="mt-4 grid gap-3">
        <x-ui.input name="pollQuestion" label="Pergunta" placeholder="Qual tema devemos revisar?" maxlength="160" required />
        <div>
            <label for="poll-options" class="mb-1 block text-sm font-semibold">Alternativas, uma por linha (de 2 a 6)</label>
            <textarea id="poll-options" class="field-input" wire:model="pollOptions" rows="4" maxlength="800" required @error('pollOptions') aria-invalid="true" aria-describedby="poll-options-error" @enderror></textarea>
            @error('pollOptions') <p id="poll-options-error" class="mt-1 text-sm font-medium text-erro">{{ $message }}</p> @enderror
        </div>
        @include('livewire.classrooms.tools.counts', ['model' => 'pollCounts'])
        <x-ui.button type="submit" class="justify-self-start" wire:loading.attr="disabled" wire:target="publishPoll">Publicar votação</x-ui.button>
    </form>
</div>
