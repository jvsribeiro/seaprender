<div>
    @if ($onForSite)
        <button
            type="button"
            class="account-menu-item account-menu-switch"
            role="switch"
            aria-checked="{{ $enabled ? 'true' : 'false' }}"
            aria-labelledby="ia-do-professor"
            aria-describedby="ia-do-professor-dica"
            wire:click="setEnabled({{ $enabled ? 'false' : 'true' }})"
            wire:loading.attr="disabled"
        >
            <span class="min-w-0">
                <span id="ia-do-professor" class="block">Usar a IA</span>
                <span id="ia-do-professor-dica" class="block font-normal">
                    @if (! $connected)
                        {{ $enabled ? 'Ligada, mas ainda não conectada no servidor.' : 'Desligada só para você.' }}
                    @else
                        {{ $enabled ? 'Ligada nas suas telas.' : 'Desligada só para você.' }}
                    @endif
                </span>
            </span>
            <span class="switch-track" aria-hidden="true"></span>
        </button>
    @else
        <p class="account-menu-item cursor-default font-normal">A administração desligou a IA para todos os professores.</p>
    @endif
</div>
