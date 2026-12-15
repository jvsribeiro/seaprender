<div class="card">
    @include('livewire.classrooms.tools.header', [
        'description' => 'Cada aluno manda até 3 palavras. As mais repetidas ficam maiores, e a nuvem abre em tela cheia no mural.',
    ])

    <p id="cloud-templates-label" class="mt-4 text-sm font-semibold">Comece por um modelo</p>
    <div class="mt-2 flex flex-wrap gap-2" role="group" aria-labelledby="cloud-templates-label">
        @foreach ($cloudTemplates as $template)
            <button
                type="button"
                class="chip"
                wire:key="cloud-template-{{ $loop->index }}"
                data-question="{{ $template['question'] }}"
                x-on:click="$wire.cloudQuestion = $el.dataset.question"
            >{{ $template['label'] }}</button>
        @endforeach
    </div>

    <form wire:submit="publishWordCloud" class="mt-4 grid gap-3">
        <x-ui.input name="cloudQuestion" label="Pergunta" placeholder="O que vem à sua cabeça quando você pensa em HTML?" maxlength="160" required />
        @include('livewire.classrooms.tools.counts', ['model' => 'cloudCounts'])
        <x-ui.button type="submit" class="justify-self-start" wire:loading.attr="disabled" wire:target="publishWordCloud">Publicar nuvem</x-ui.button>
    </form>
</div>
