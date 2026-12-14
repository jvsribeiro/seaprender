<div class="grid grid-cols-1 gap-6">
    <x-ui.hero title="Procurar turmas" subtitle="Encontre a sua turma e entre com o código que o professor passou.">
        <div class="max-w-sm">
            <label for="busca" class="mb-1 block text-sm font-semibold">Turma, curso ou professor</label>
            <input id="busca" type="search" class="field-input" wire:model.live.debounce.300ms="search" data-tour="browse-search">
        </div>
    </x-ui.hero>

    <ol class="steps" aria-label="Como entrar em uma turma">
        <li class="step"><span class="step-number" aria-hidden="true">1</span><span><strong>Procure a turma</strong> pelo nome, curso ou professor.</span></li>
        <li class="step"><span class="step-number" aria-hidden="true">2</span><span><strong>Clique em "Entrar com código"</strong> no cartão da turma.</span></li>
        <li class="step"><span class="step-number" aria-hidden="true">3</span><span><strong>Digite o código</strong> que o professor mostrou na aula.</span></li>
    </ol>

    {{-- The chosen classroom may have left the list (archived, or the student was removed) after the page loaded. --}}
    @unless ($classrooms->contains('id', $joining))
        @error('code')
            <p class="alert" role="alert">{{ $message }}</p>
        @enderror
    @endunless

    @if ($classrooms->isEmpty())
        <div class="card">
            <x-ui.empty :title="$search === '' ? 'Nenhuma turma aberta' : 'Nada encontrado'" sprite="lens">
                @if ($search === '')
                    Assim que o professor abrir uma turma, ela aparece aqui.
                @else
                    Confira o nome com o professor ou procure pelo nome dele.
                @endif
            </x-ui.empty>
        </div>
    @else
        <div>
            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($classrooms as $classroom)
                    <article class="card flex flex-col p-0" wire:key="classroom-{{ $classroom->id }}">
                        <x-classroom-cover :classroom="$classroom" />
                        <div class="flex flex-1 flex-col gap-3 p-4">
                            <div class="min-w-0">
                                <h2 class="wrap-anywhere font-marca text-lg font-semibold text-azul">{{ $classroom->name }}</h2>
                                <p class="mt-1 text-sm">{{ $classroom->course }} · {{ $classroom->curricular_unit }}</p>
                                <p class="mt-1 text-sm">{{ $classroom->period }} · {{ $classroom->teacher->name }}</p>
                            </div>
                            <div class="mt-auto">
                                @php($status = $classroom->enrollments->first()?->status)
                                @if ($status === \App\Enums\EnrollmentStatus::Active)
                                    <x-ui.button variant="secondary" :href="route('classrooms.show', $classroom)">Abrir turma</x-ui.button>
                                @elseif ($status === \App\Enums\EnrollmentStatus::Rejected)
                                    <x-ui.badge tone="muted">Solicitação recusada</x-ui.badge>
                                    <p class="mt-1 text-sm">Fale com o professor.</p>
                                @elseif ($joining === $classroom->id)
                                    <form wire:submit="join" class="grid gap-2" x-data x-init="$nextTick(() => $refs.code.focus())">
                                        <label for="codigo-{{ $classroom->id }}" class="text-sm font-semibold">Código da turma</label>
                                        <input
                                            id="codigo-{{ $classroom->id }}"
                                            x-ref="code"
                                            type="text"
                                            class="field-input font-marca uppercase tracking-[0.2em]"
                                            autocomplete="off"
                                            autocapitalize="characters"
                                            spellcheck="false"
                                            maxlength="20"
                                            wire:model="code"
                                            @error('code') aria-invalid="true" aria-describedby="codigo-{{ $classroom->id }}-erro" @enderror
                                        >
                                        @error('code')
                                            <p id="codigo-{{ $classroom->id }}-erro" class="text-sm font-medium text-erro" role="alert">{{ $message }}</p>
                                        @else
                                            <p class="text-sm text-noite/75">O código tem 8 letras e números. Peça ao professor.</p>
                                        @enderror
                                        <div class="flex flex-wrap gap-2">
                                            <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="join">Entrar na turma</x-ui.button>
                                            <x-ui.button variant="secondary" wire:click="chooseClassroom(null)">Cancelar</x-ui.button>
                                        </div>
                                    </form>
                                @else
                                    @if ($status === \App\Enums\EnrollmentStatus::Pending)
                                        <p class="mb-2 text-sm">Seu pedido antigo ainda aguarda o professor. Com o código você entra agora.</p>
                                    @endif
                                    <x-ui.button wire:click="chooseClassroom({{ $classroom->id }})">Entrar com código<span class="sr-only"> em {{ $classroom->name }}</span></x-ui.button>
                                @endif
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
            <div class="mt-5">{{ $classrooms->links('components.ui.pagination') }}</div>
        </div>
    @endif

    <div class="max-w-xl">
        <livewire:classrooms.join-form />
    </div>
</div>
