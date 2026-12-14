{{-- Title of a tool panel. A stage also gets the control that sends it to the projector. --}}
<div class="flex flex-wrap items-start justify-between gap-3">
    <div class="flex min-w-0 items-start gap-3">
        @include('livewire.classrooms.tools.icon', ['name' => $tile['icon'], 'class' => 'w-10 shrink-0 text-azul'])
        <div class="min-w-0">
            <h3 id="ferramenta-{{ $tile['key'] }}-titulo" class="font-marca text-2xl font-semibold text-azul">{{ $tile['name'] }}</h3>
            <p class="mt-1 text-sm">{{ $description }}</p>
        </div>
    </div>
    @if ($stage ?? false)
        <button type="button" class="chip" aria-pressed="false" x-bind:aria-pressed="fullscreen" x-on:click="toggleFullscreen()">
            <span x-text="fullscreen ? 'Sair da tela cheia' : 'Tela cheia'">Tela cheia</span>
        </button>
    @endif
</div>
@if ($stage ?? false)
    <p class="mt-2 text-sm" x-cloak x-show="fullscreenError" role="status">O navegador recusou a tela cheia. A ferramenta continua funcionando aqui.</p>
@endif
