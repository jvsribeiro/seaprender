@use('App\Enums\AptitudeLevel')

<section class="card" aria-labelledby="avaliacao-titulo" wire:key="assessment-form-{{ $assessmentId ?? 'new' }}" x-data x-init="$nextTick(() => { $el.scrollIntoView({ block: 'start' }); $el.querySelector('input').focus({ preventScroll: true }) })">
    <h2 id="avaliacao-titulo" class="font-marca text-xl font-semibold text-azul">{{ $assessmentId ? 'Corrigir avaliação' : 'Nova avaliação' }} de {{ $student->name }}</h2>
    <p class="mt-1 text-sm text-noite/80">O aluno lê tudo o que você escrever aqui.</p>

    <form wire:submit="saveAssessment" class="mt-4 grid gap-5">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-[minmax(0,1fr)_12rem]">
            <x-ui.input name="title" label="O que foi avaliado" maxlength="160" placeholder="Projeto do cardápio em HTML" autocomplete="off" />
            <x-ui.input name="assessedOn" label="Data" type="date" :max="today()->toDateString()" />
        </div>

        <details>
            <summary class="btn-quiet text-sm text-azul">O que cada nível quer dizer</summary>
            <x-trail.scale class="mt-3" />
        </details>

        @foreach ($fields as $field)
            @php($id = $field['aptitude']->id)
            <fieldset class="min-w-0 border-t-2 border-noite/10 pt-3" wire:key="level-{{ $id }}">
                <legend class="float-left w-full font-semibold">{{ $field['aptitude']->name }}</legend>
                <div class="clear-both text-sm text-noite/80">
                    @if ($field['aptitude']->description)
                        <p>{{ $field['aptitude']->description }}</p>
                    @endif
                    @if ($field['previous'])
                        <p class="font-semibold">Na última vez: {{ $field['previous']->value }} · {{ $field['previous']->label() }}</p>
                    @endif
                </div>
                <div class="level-options mt-2">
                    <label class="option text-sm">
                        <input type="radio" class="size-4 shrink-0 accent-azul" name="level-{{ $id }}" value="" wire:model="levels.{{ $id }}">
                        Não observei agora
                    </label>
                    @foreach (AptitudeLevel::cases() as $level)
                        <label class="option text-sm" wire:key="level-{{ $id }}-{{ $level->value }}">
                            <input type="radio" class="size-4 shrink-0 accent-azul" name="level-{{ $id }}" value="{{ $level->value }}" wire:model="levels.{{ $id }}">
                            <x-trail.cell :level="$level" bare />
                            <span class="min-w-0">{{ $level->label() }}</span>
                        </label>
                    @endforeach
                </div>
                @error("levels.{$id}") <p class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p> @enderror
            </fieldset>
        @endforeach

        <div>
            <label for="comment" class="mb-1 block text-sm font-semibold">Comentário</label>
            <textarea id="comment" rows="4" maxlength="2000" class="field-input" wire:model="comment" aria-describedby="comment-ajuda @error('comment') comment-erro @enderror" @error('comment') aria-invalid="true" @enderror></textarea>
            <p id="comment-ajuda" class="mt-1 text-sm text-noite/80">Comece pelo que deu certo e conte o que você viu o aluno fazer.</p>
            @error('comment') <p id="comment-erro" class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="nextStep" class="mb-1 block text-sm font-semibold">Próximo passo</label>
            <textarea id="nextStep" rows="2" maxlength="500" class="field-input" wire:model="nextStep" aria-describedby="nextStep-ajuda @error('nextStep') nextStep-erro @enderror" @error('nextStep') aria-invalid="true" @enderror></textarea>
            <p id="nextStep-ajuda" class="mt-1 text-sm text-noite/80">O que fazer até a próxima avaliação. É o que mais ajuda quem está nos níveis 1 e 2.</p>
            @error('nextStep') <p id="nextStep-erro" class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p> @enderror
        </div>

        @error('levels') <p class="alert" role="alert">{{ $message }}</p> @enderror

        <div class="flex flex-wrap items-center gap-3">
            <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="saveAssessment">{{ $assessmentId ? 'Salvar correção' : 'Salvar avaliação' }}</x-ui.button>
            <x-ui.button variant="secondary" wire:click="cancel">Cancelar</x-ui.button>
        </div>
    </form>
</section>
