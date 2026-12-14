@php($pointSettings = $room->pointSettings())
<div class="room-points" role="status">
    <p class="font-semibold">
        SenaCoins da lojinha: participação +{{ $pointSettings['played'] }} · 1º +{{ $pointSettings['first'] }} · 2º +{{ $pointSettings['second'] }} · 3º +{{ $pointSettings['third'] }}
    </p>
    @if ($pointsPending)
        <p class="text-sm">Você escolheu dar os SenaCoins depois. Os jogadores só recebem quando você clicar.</p>
        @if ($classroom->isActive())
            <x-ui.button class="mt-2" wire:click="releasePoints" wire:loading.attr="disabled" wire:target="releasePoints">Dar os SenaCoins da partida</x-ui.button>
        @else
            <p class="text-sm font-semibold">Reabra a turma para dar os SenaCoins.</p>
        @endif
    @else
        <p class="text-sm">Já entregues a quem jogou. Cada aluno recebeu um aviso no sininho.</p>
    @endif
</div>
