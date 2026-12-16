<form wire:submit="saveReview" class="mt-2 grid max-w-prose gap-4" x-data x-init="$nextTick(() => { $el.scrollIntoView({ block: 'center' }); $el.querySelector('textarea').focus({ preventScroll: true }) })">
    <p class="text-sm text-noite/80">
        Hoje: {{ $summary['reached'] }} de {{ $summary['aptitudes'] }} aptidões por conta própria e {{ $summary['improved'] }} que {{ $summary['improved'] === 1 ? 'subiu' : 'subiram' }} desde o início.
        @if ($summary['seen'] < $summary['aptitudes'])
            Sem avaliação: {{ $aptitudes->whereNull('latest')->pluck('name')->join(', ', ' e ') }}.
        @endif
    </p>
    <div>
        <label for="opinion" class="mb-1 block text-sm font-semibold">Parecer final</label>
        <textarea id="opinion" rows="6" maxlength="4000" class="field-input" wire:model="opinion" aria-describedby="opinion-ajuda @error('opinion') opinion-erro @enderror" @error('opinion') aria-invalid="true" @enderror></textarea>
        <p id="opinion-ajuda" class="mt-1 text-sm text-noite/80">O que o aluno sabe fazer agora nesta matéria e como ele chegou até aqui.</p>
        @error('opinion') <p id="opinion-erro" class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p> @enderror
    </div>
    <div>
        <label for="nextStep" class="mb-1 block text-sm font-semibold">Para seguir em frente (opcional)</label>
        <textarea id="nextStep" rows="2" maxlength="500" class="field-input" wire:model="nextStep" @error('nextStep') aria-invalid="true" aria-describedby="nextStep-erro" @enderror></textarea>
        @error('nextStep') <p id="nextStep-erro" class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p> @enderror
    </div>
    <p class="text-sm text-noite/80">Depois de salvo, o aluno recebe um aviso e as avaliações ficam fechadas. Dá para reabrir a trilha.</p>
    <div class="flex flex-wrap items-center gap-3">
        <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="saveReview">{{ $review ? 'Salvar parecer' : 'Entregar relatório final' }}</x-ui.button>
        <x-ui.button variant="secondary" wire:click="cancel">Cancelar</x-ui.button>
    </div>
</form>
