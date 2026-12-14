<div class="card">
    @include('livewire.classrooms.tools.header', [
        'description' => 'Distribua os alunos aleatoriamente em grupos de tamanhos parecidos e publique no mural.',
    ])

    <form wire:submit="drawGroups" class="mt-4 flex flex-wrap items-start gap-3">
        <x-ui.input name="groupCount" label="Número de grupos" type="number" inputmode="numeric" min="2" max="20" required />
        <x-ui.button type="submit" class="sm:mt-6" wire:loading.attr="disabled" wire:target="drawGroups">{{ $groups ? 'Sortear de novo' : 'Sortear grupos' }}</x-ui.button>
    </form>

    @if ($groups)
        <ol class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3" aria-label="Grupos sorteados">
            @foreach ($groups as $group)
                <li class="wrap-anywhere border-2 border-noite/10 bg-creme p-3 text-sm" wire:key="drawn-group-{{ $loop->iteration }}">
                    <span class="font-marca text-base font-semibold text-azul">Grupo {{ $loop->iteration }}</span>
                    <span class="mt-1 block">{{ implode(', ', $group) }}</span>
                </li>
            @endforeach
        </ol>
        <div class="mt-4">
            @if ($groupsPostId)
                <x-ui.button variant="secondary" :href="route('classrooms.show', $classroom).'#post-'.$groupsPostId">Ver grupos no mural</x-ui.button>
            @else
                <x-ui.button variant="secondary" wire:click="publishGroups" wire:loading.attr="disabled" wire:target="publishGroups">Publicar grupos</x-ui.button>
            @endif
        </div>
        <p class="mt-2 text-sm">No mural os nomes aparecem abreviados.</p>
    @endif
</div>
