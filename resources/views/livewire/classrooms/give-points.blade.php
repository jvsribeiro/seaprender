<div class="give-points">
    <p class="text-sm"><strong>1.</strong> Marque os alunos. <strong>2.</strong> Clique num motivo ou dê outro valor. Os SenaCoins entram na hora e o aluno recebe um aviso.</p>

    @if ($students->isEmpty())
        <p class="mt-3 text-sm font-semibold">Matricule um aluno para dar SenaCoins.</p>
    @else
        <div class="mt-3 flex flex-wrap items-center gap-3 text-sm">
            <button type="button" class="btn-quiet font-semibold" wire:click="$set('selectedStudents', {{ $students->pluck('id')->map(fn ($id) => (string) $id)->toJson() }})">Marcar todos</button>
            <button type="button" class="btn-quiet font-semibold" wire:click="$set('selectedStudents', [])">Limpar</button>
            <span aria-live="polite">{{ count($selectedStudents) }} de {{ $students->count() }} marcados</span>
        </div>

        <fieldset class="mt-2">
            <legend class="sr-only">Alunos que vão receber os SenaCoins</legend>
            <div class="student-picker">
                @foreach ($students as $student)
                    <label class="student-pick" wire:key="pick-{{ $student->id }}">
                        <input type="checkbox" value="{{ $student->id }}" wire:model.live="selectedStudents">
                        <span class="min-w-0 flex-1 truncate">{{ $student->name }}</span>
                        <span class="shrink-0 font-marca font-bold tabular-nums text-azul">{{ (int) $balances->get($student->id, 0) }} SenaCoins</span>
                    </label>
                @endforeach
            </div>
        </fieldset>
        @error('selectedStudents') <p class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p> @enderror
        @error('studentId') <p class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p> @enderror

        <div class="mt-3 flex flex-wrap gap-2" role="group" aria-label="Motivos prontos">
            @foreach ($presets as $index => $preset)
                <button type="button" class="preset" wire:click="awardPreset({{ $index }})" wire:loading.attr="disabled" wire:target="awardPreset,awardCustom" wire:key="preset-{{ $index }}-{{ md5($preset['label']) }}">
                    <span class="preset-points">+{{ $preset['points'] }}</span>
                    <span>{{ $preset['label'] }}</span>
                </button>
            @endforeach
        </div>

        <form wire:submit="awardCustom" class="give-points-custom">
            <div>
                <label for="give-points-value" class="mb-1 block text-sm font-semibold">Outro valor</label>
                <input id="give-points-value" type="number" min="1" max="{{ \App\Enums\PointRule::MAX_POINTS }}" class="field-input font-marca tabular-nums" wire:model="customPoints" @error('customPoints') aria-invalid="true" aria-describedby="give-points-value-error" @enderror>
                @error('customPoints') <p id="give-points-value-error" class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p> @enderror
            </div>
            <div class="min-w-0">
                <label for="give-points-reason" class="mb-1 block text-sm font-semibold">Motivo</label>
                <input id="give-points-reason" type="text" maxlength="160" class="field-input" wire:model="customReason" placeholder="Ex.: ajudou um colega" @error('customReason') aria-invalid="true" aria-describedby="give-points-reason-error" @enderror>
                @error('customReason') <p id="give-points-reason-error" class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p> @enderror
            </div>
            <x-ui.button type="submit" class="sm:mt-6" wire:loading.attr="disabled" wire:target="awardPreset,awardCustom">Dar SenaCoins</x-ui.button>
        </form>

        <details class="mt-4 text-sm">
            <summary class="cursor-pointer font-semibold">Editar motivos prontos</summary>
            <ul class="mt-2 grid gap-1">
                @foreach ($presets as $index => $preset)
                    <li class="flex items-center justify-between gap-3" wire:key="preset-row-{{ $index }}-{{ md5($preset['label']) }}">
                        <span class="min-w-0 wrap-anywhere">{{ $preset['label'] }} · {{ $preset['points'] }} SenaCoins</span>
                        <button type="button" class="btn-quiet text-erro" wire:click="removePreset({{ $index }})">Remover<span class="sr-only"> {{ $preset['label'] }}</span></button>
                    </li>
                @endforeach
            </ul>
            <form wire:submit="addPreset" class="mt-3 grid grid-cols-1 items-start gap-3 sm:grid-cols-[minmax(0,1fr)_8rem_auto]">
                <x-ui.input name="presetLabel" label="Novo motivo" maxlength="60" />
                <x-ui.input name="presetPoints" label="SenaCoins" type="number" min="1" max="1000" />
                <x-ui.button type="submit" variant="secondary" class="sm:mt-6">Adicionar</x-ui.button>
            </form>
        </details>
    @endif
</div>
