@props([
    'instantHint',
    'laterHint',
    'valueLabel' => 'Quanto vale',
    'valueHint' => null,
])

<fieldset {{ $attributes->merge(['class' => 'points-settings']) }}>
    <legend class="points-settings-title">
        <x-pixel name="coin" class="w-6 shrink-0" />
        SenaCoins na lojinha
    </legend>

    <div class="points-settings-grid">
        <div class="min-w-0">
            <label for="points" class="mb-1 block text-sm font-semibold">{{ $valueLabel }}</label>
            <div class="flex flex-wrap items-center gap-2">
                <input id="points" type="number" min="0" max="1000" inputmode="numeric" class="field-input w-28 font-marca text-lg font-bold tabular-nums" wire:model="points" @error('points') aria-invalid="true" aria-describedby="points-erro" @enderror>
                <span class="text-sm font-semibold">SenaCoins</span>
            </div>
            @error('points')
                <p id="points-erro" class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p>
            @else
                @if ($valueHint)
                    <p class="mt-1 text-sm text-noite/75">{{ $valueHint }}</p>
                @endif
            @enderror
            {{ $extra ?? '' }}
        </div>

        <fieldset class="min-w-0">
            <legend class="mb-1 text-sm font-semibold">Quando o aluno recebe</legend>
            <div class="grid gap-2">
                <label class="timing-option">
                    <input type="radio" name="pointsTiming" value="instant" wire:model="pointsTiming">
                    <span><span class="block font-semibold">Na hora</span><span class="block text-sm">{{ $instantHint }}</span></span>
                </label>
                <label class="timing-option">
                    <input type="radio" name="pointsTiming" value="later" wire:model="pointsTiming">
                    <span><span class="block font-semibold">Quando eu liberar</span><span class="block text-sm">{{ $laterHint }}</span></span>
                </label>
            </div>
        </fieldset>
    </div>

    {{ $slot }}
</fieldset>
