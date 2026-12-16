<div class="grid grid-cols-1 gap-5">
    @error('title')
        <p class="alert" role="alert">{{ $message }}</p>
    @enderror

    @if ($canManage)
        <x-ui.card class="flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0 flex-1 basis-64">
                <h2 class="font-marca text-xl font-semibold text-azul">Formulários da turma</h2>
                <p class="mt-1 text-sm">Monte perguntas de assinalar, dissertativas ou de enviar arquivo, publique no mural e leia as respostas de cada aluno. Nos campos de texto o navegador bloqueia copiar e colar, a não ser que você libere no formulário.</p>
            </div>
            @if ($classroom->isActive())
                <x-ui.button :href="route('forms.create', $classroom)">Criar formulário</x-ui.button>
            @endif
        </x-ui.card>
    @endif

    @if ($forms->isEmpty())
        <div class="card">
            <x-ui.empty title="Nenhum formulário ainda" sprite="clipboard">
                @if ($canManage)
                    Crie o primeiro: escolha o tipo de cada pergunta e publique quando estiver pronto.
                @else
                    Quando o professor publicar um formulário, ele aparece aqui.
                @endif
            </x-ui.empty>
        </div>
    @else
        @foreach ($forms as $form)
            @php($questionCount = count($form->questions))
            <article class="card flex flex-wrap items-center justify-between gap-4" wire:key="form-{{ $form->id }}">
                <div class="min-w-0 flex-1 basis-56">
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($canManage || $form->isClosed())
                            <x-ui.badge :tone="$form->isPublished() ? 'blue' : 'muted'">{{ $form->status->label() }}</x-ui.badge>
                        @endif
                        @if (! $canManage && $form->answered)
                            <x-ui.badge>Respondido</x-ui.badge>
                        @endif
                    </div>
                    <h2 class="mt-1 wrap-anywhere font-marca text-lg font-semibold text-azul">{{ $form->title }}</h2>
                    <p class="text-sm">
                        {{ $questionCount }} {{ $questionCount === 1 ? 'pergunta' : 'perguntas' }}
                        @if ($canManage && ! $form->isDraft())
                            · {{ $form->responses_count }} de {{ $studentCount }} {{ $studentCount === 1 ? 'aluno respondeu' : 'alunos responderam' }}
                        @endif
                    </p>
                    @if ($canManage && ! $form->isDraft() && $studentCount > 0)
                        <progress class="mt-1 block h-2 w-full max-w-52 accent-azul" value="{{ $form->responses_count }}" max="{{ $studentCount }}" aria-label="Respostas recebidas em {{ $form->title }}"></progress>
                    @endif
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    @if ($canManage)
                        @if ($form->isDraft())
                            @if ($classroom->isActive())
                                <x-ui.button wire:click="publish({{ $form->id }})" wire:loading.attr="disabled" wire:target="publish({{ $form->id }})">Publicar</x-ui.button>
                            @endif
                        @else
                            <x-ui.button :href="route('forms.results', $form)">Ver respostas</x-ui.button>
                        @endif
                        @if ($form->isPublished())
                            <x-ui.button variant="secondary" x-on:click="$copyLink('{{ route('forms.show', $form) }}')">Copiar link<span class="sr-only"> de {{ $form->title }}</span></x-ui.button>
                        @endif
                        @if ($classroom->isActive())
                            <x-ui.button variant="secondary" :href="route('forms.edit', $form)">Editar</x-ui.button>
                        @endif
                        <x-ui.button variant="secondary" :href="route('forms.show', $form)">Prévia</x-ui.button>
                        @if ($form->isPublished())
                            <x-ui.confirm title="Encerrar este formulário?" label="Encerrar" action="close({{ $form->id }})">
                                <x-slot:trigger>
                                    <button type="button" class="btn-quiet text-sm">Encerrar<span class="sr-only"> {{ $form->title }}</span></button>
                                </x-slot:trigger>
                                Quem ainda não respondeu não consegue mais enviar. As respostas recebidas continuam guardadas.
                            </x-ui.confirm>
                        @endif
                        <x-ui.confirm title="Excluir este formulário?" label="Excluir" action="remove({{ $form->id }})">
                            <x-slot:trigger>
                                <button type="button" class="btn-quiet text-sm text-erro">Excluir<span class="sr-only"> {{ $form->title }}</span></button>
                            </x-slot:trigger>
                            As respostas dos alunos e a publicação no mural também são apagadas.
                        </x-ui.confirm>
                    @elseif ($form->answered)
                        <x-ui.button variant="secondary" :href="route('forms.show', $form)">Ver minhas respostas</x-ui.button>
                    @elseif ($form->isPublished() && $classroom->isActive())
                        <x-ui.button :href="route('forms.show', $form)">Responder</x-ui.button>
                    @else
                        <span class="text-sm font-semibold text-noite/75">Não recebe mais respostas</span>
                    @endif
                </div>
            </article>
        @endforeach
        <div>{{ $forms->links('components.ui.pagination') }}</div>
    @endif
</div>
