<x-ui.card :title="$isNew ? 'Escolha as aptidões da turma' : 'Aptidões da turma'">
    <p id="editor-de-aptidoes" tabindex="-1" class="mt-1 text-sm text-noite/80">
        @if ($isNew)
            Aptidão é o que você quer observar nos alunos durante o curso. Comece com esta lista, troque o que quiser e junte as da sua matéria.
        @else
            Mudar o nome muda também nas avaliações já feitas. Tirar da lista uma aptidão já avaliada só arquiva: ela continua nas trilhas em que apareceu.
        @endif
    </p>
    <p class="mt-2 text-sm text-noite/80">Escreva uma ação que dá para ver, como "Monta uma página a partir de um desenho".</p>

    <form wire:submit="save" class="mt-4 grid gap-4">
        @error('aptitudes') <p class="alert" role="alert">{{ $message }}</p> @enderror

        <ol class="grid gap-3">
            @foreach ($aptitudes as $index => $aptitude)
                <li class="min-w-0 border-2 border-noite/10 bg-creme/50 p-3" wire:key="aptitude-{{ $index }}">
                    <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                        <p class="font-marca font-semibold text-azul" aria-hidden="true">Aptidão {{ $index + 1 }}</p>
                        <div class="flex flex-wrap items-center gap-3">
                            @if (in_array($aptitude['id'] ?? null, $assessedIds, true))
                                <x-ui.badge tone="muted">Já avaliada</x-ui.badge>
                            @endif
                            @if ($index > 0)
                                <button type="button" class="btn-quiet text-sm text-azul" wire:click="moveAptitude({{ $index }}, -1)">Subir<span class="sr-only"> aptidão {{ $index + 1 }}</span></button>
                            @endif
                            @if ($index < count($aptitudes) - 1)
                                <button type="button" class="btn-quiet text-sm text-azul" wire:click="moveAptitude({{ $index }}, 1)">Descer<span class="sr-only"> aptidão {{ $index + 1 }}</span></button>
                            @endif
                            @if (count($aptitudes) > 1)
                                <button type="button" class="btn-quiet text-sm text-erro" wire:click="removeAptitude({{ $index }})">Tirar<span class="sr-only"> aptidão {{ $index + 1 }}</span></button>
                            @endif
                        </div>
                    </div>
                    <div class="mt-2 grid grid-cols-1 gap-3 lg:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
                        <x-ui.input name="aptitudes.{{ $index }}.name" label="Nome" maxlength="80" autocomplete="off" />
                        <x-ui.input name="aptitudes.{{ $index }}.description" label="O que observar (opcional)" maxlength="300" autocomplete="off" />
                    </div>
                </li>
            @endforeach
        </ol>

        @if (count($aptitudes) < $max)
            <div><button type="button" class="btn-quiet text-sm text-azul" wire:click="addAptitude">Adicionar aptidão</button></div>
        @else
            <p class="text-sm text-noite/80">A turma pode ter até {{ $max }} aptidões.</p>
        @endif

        @if ($unlisted->isNotEmpty())
            <div class="border-t-2 border-noite/10 pt-3">
                <p class="text-sm font-semibold">Fora da lista</p>
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach ($unlisted as $aptitude)
                        <button type="button" class="chip" wire:click="restoreAptitude({{ $aptitude->id }})" wire:key="unlisted-{{ $aptitude->id }}" @disabled(count($aptitudes) >= $max)>Voltar a usar: {{ $aptitude->name }}</button>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="flex flex-wrap items-center gap-3">
            <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">{{ $isNew ? 'Usar estas aptidões' : 'Salvar aptidões' }}</x-ui.button>
            @unless ($isNew)
                <x-ui.button variant="secondary" wire:click="$dispatch('aptitudes-closed')">Cancelar</x-ui.button>
            @endunless
        </div>
    </form>
</x-ui.card>
