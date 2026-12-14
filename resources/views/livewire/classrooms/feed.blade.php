<div class="grid grid-cols-1 gap-5">
    @error('classroom')
        <p class="alert" role="alert">{{ $message }}</p>
    @enderror

    @if ($canManage && $classroom->isActive())
        @if ($composing)
            <form wire:submit="publish" class="card grid grid-cols-1 gap-4 sm:grid-cols-2">
                <h2 class="font-marca text-xl font-semibold text-azul sm:col-span-2">Nova publicação</h2>

                <fieldset class="sm:col-span-2">
                    <legend class="mb-1 block text-sm font-semibold">O que você vai publicar?</legend>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($postTypes as $postType)
                            <button type="button" class="chip" aria-pressed="{{ $type === $postType->value ? 'true' : 'false' }}" wire:click="$set('type', '{{ $postType->value }}')" wire:key="type-{{ $postType->value }}">{{ $postType->label() }}</button>
                        @endforeach
                    </div>
                    <p class="mt-2 text-sm" aria-live="polite">{{ \App\Enums\PostType::tryFrom($type)?->hint() }}</p>
                    @error('type') <p class="mt-1 text-sm font-medium text-erro">{{ $message }}</p> @enderror
                </fieldset>

                <div class="sm:col-span-2"><x-ui.input name="title" label="Título" maxlength="160" /></div>

                <div class="sm:col-span-2">
                    <div class="mb-1 flex flex-wrap items-end justify-between gap-2">
                        <label for="body" class="block text-sm font-semibold">Texto</label>
                        @if ($aiAvailable)
                            <div class="flex flex-wrap items-center gap-2">
                                @if ($bodyBeforeAi !== null)
                                    <button type="button" class="btn-quiet text-sm" wire:click="undoEnrich">Desfazer</button>
                                @endif
                                <button type="button" class="ai-button" wire:click="enrichWithAi" wire:loading.attr="disabled" wire:target="enrichWithAi">
                                    <span wire:loading.remove wire:target="enrichWithAi"><span aria-hidden="true">✨</span> Melhorar texto com IA</span>
                                    <span wire:loading wire:target="enrichWithAi">Escrevendo…</span>
                                </button>
                            </div>
                        @endif
                    </div>
                    <textarea id="body" rows="5" maxlength="5000" class="field-input" wire:model="body" @error('body') aria-invalid="true" aria-describedby="body-erro" @enderror></textarea>
                    @error('body')
                        <p id="body-erro" class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p>
                    @else
                        @if ($aiAvailable)
                            <p class="mt-1 text-sm text-noite/70">Escreva do seu jeito e clique em "Melhorar texto com IA". Ela organiza o texto sem mudar as informações, e você revisa antes de publicar.</p>
                        @endif
                    @enderror
                </div>

                <div>
                    <label for="subjectId" class="mb-1 block text-sm font-semibold">Matéria</label>
                    <select id="subjectId" class="field-input" wire:model="subjectId">
                        <option value="">Sem matéria</option>
                        @foreach ($subjects as $subject)
                            <option value="{{ $subject->id }}" wire:key="subject-option-{{ $subject->id }}">{{ $subject->name }}</option>
                        @endforeach
                    </select>
                </div>

                @if (in_array($type, ['activity', 'exercise']))
                    <x-ui.input name="dueOn" label="Entrega" type="date" />
                @endif

                <div class="sm:col-span-2"><x-ui.input name="url" label="{{ $type === 'link' ? 'Link' : 'Link (opcional)' }}" type="url" placeholder="https://" /></div>

                <div class="sm:col-span-2">
                    <label for="attachment" class="mb-1 block text-sm font-semibold">{{ $type === 'slide' ? 'Arquivo' : 'Arquivo (opcional)' }}</label>
                    <input id="attachment" type="file" class="field-input" accept=".pdf,.ppt,.pptx,.doc,.docx,.xls,.xlsx,.txt,.png,.jpg,.jpeg,.zip" wire:model="attachment">
                    <p wire:loading wire:target="attachment" class="mt-1 text-sm">Enviando arquivo…</p>
                    @error('attachment')
                        <p class="mt-1 text-sm font-medium text-erro">{{ $message }}</p>
                    @else
                        <p class="mt-1 text-sm text-noite/70">PDF, PowerPoint, Word, Excel, imagem ou ZIP, até 12 MB.</p>
                    @enderror
                </div>

                <div class="flex flex-wrap gap-3 sm:col-span-2">
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="attachment,publish,enrichWithAi">Publicar</x-ui.button>
                    <x-ui.button variant="secondary" wire:click="$set('composing', false)">Cancelar</x-ui.button>
                </div>
            </form>
        @else
            <div class="card quick-actions" data-tour="mural-create">
                <div class="min-w-0">
                    <h2 class="font-marca text-lg font-semibold text-azul">O que vamos fazer hoje?</h2>
                    <p class="text-sm">Publique um recado ou crie uma atividade para a turma.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <x-ui.button wire:click="$set('composing', true)">Nova publicação</x-ui.button>
                    <x-ui.button variant="secondary" :href="route('quizzes.create', $classroom)">Criar quiz</x-ui.button>
                    @if (Route::has('forms.create'))
                        <x-ui.button variant="secondary" :href="route('forms.create', $classroom)">Criar formulário</x-ui.button>
                    @endif
                    <x-ui.button variant="secondary" :href="route('classrooms.show', [$classroom, 'aba' => 'ferramentas'])">Ferramentas da aula</x-ui.button>
                </div>
            </div>
        @endif
    @endif

    @if ($subjects->isNotEmpty() || $canManage)
        <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Filtrar por matéria">
            <button type="button" class="chip" aria-pressed="{{ $filterSubject === 0 ? 'true' : 'false' }}" wire:click="$set('filterSubject', 0)">Todas</button>
            @foreach ($subjects as $subject)
                <button type="button" class="chip" aria-pressed="{{ $filterSubject === $subject->id ? 'true' : 'false' }}" wire:click="$set('filterSubject', {{ $subject->id }})" wire:key="subject-{{ $subject->id }}">{{ $subject->name }}</button>
            @endforeach
        </div>
    @endif

    @if ($canManage)
        <details class="card py-3">
            <summary class="cursor-pointer font-marca font-semibold text-azul">Organizar matérias</summary>
            <p class="mt-2 text-sm">Matérias viram filtros no mural, para a turma achar o conteúdo mais rápido.</p>
            <form wire:submit="addSubject" class="mt-3 flex flex-wrap items-start gap-3">
                <div class="min-w-48 flex-1"><x-ui.input name="newSubject" label="Nova matéria" maxlength="80" /></div>
                <x-ui.button type="submit" class="sm:mt-6">Adicionar</x-ui.button>
            </form>
            @if ($subjects->isNotEmpty())
                <ul class="mt-3 grid gap-1">
                    @foreach ($subjects as $subject)
                        <li class="flex items-center justify-between gap-3" wire:key="subject-row-{{ $subject->id }}">
                            {{ $subject->name }}
                            <x-ui.confirm title="Excluir esta matéria?" label="Excluir" action="removeSubject({{ $subject->id }})">
                                <x-slot:trigger>
                                    <button type="button" class="btn-quiet text-sm text-erro">Excluir<span class="sr-only"> {{ $subject->name }}</span></button>
                                </x-slot:trigger>
                                As publicações continuam no mural, só ficam sem matéria.
                            </x-ui.confirm>
                        </li>
                    @endforeach
                </ul>
            @endif
        </details>
    @endif

    @if ($posts->isEmpty())
        <div class="card">
            <x-ui.empty title="Nada no mural ainda" sprite="trophy">
                @if ($canManage)
                    Publique um aviso, uma atividade, um slide ou um link.
                @else
                    Quando o professor publicar, aparece aqui.
                @endif
            </x-ui.empty>
        </div>
    @else
        @foreach ($posts as $post)
            @php
                $totals = $reactionTotals->get($post->id, collect());
                $ownReaction = $ownReactions->get($post->id);
            @endphp
            <article id="post-{{ $post->id }}" @class(['card scroll-mt-20', 'post-pinned' => $post->pinned_at]) wire:key="post-{{ $post->id }}" @if ($loop->first) data-tour="mural-post" @endif>
                <div class="flex items-start gap-3">
                    <x-pixel :name="$post->type->sprite()" class="w-9 shrink-0" />
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <x-ui.badge>{{ $post->liveQuiz?->isQuestionGame() ? 'Se Pergunta' : $post->type->label() }}</x-ui.badge>
                            @if ($post->subject)
                                <x-ui.badge tone="muted">{{ $post->subject->name }}</x-ui.badge>
                            @endif
                            @if ($post->pinned_at)
                                <span class="badge badge-pin"><span aria-hidden="true">📌</span> Fixado</span>
                            @endif
                        </div>
                        <h2 class="mt-1 wrap-anywhere font-marca text-lg font-semibold text-azul">{{ $post->title }}</h2>
                        <p class="text-sm text-noite/75">{{ $post->author?->name ?? 'Professor' }} · {{ $post->created_at->diffForHumans() }}</p>
                    </div>
                </div>

                @if ($post->body)
                    <p class="post-body mt-3 whitespace-pre-line wrap-anywhere">{{ $post->body }}</p>
                @endif

                @if ($post->due_on)
                    <p class="mt-3 text-sm font-semibold">Entrega até {{ $post->due_on->format('d/m/Y') }}</p>
                @endif

                @if ($post->url || $post->file_path || $post->quiz_id || $post->form_id || $post->liveQuiz)
                    <div class="mt-3 flex flex-wrap gap-3">
                        @if ($post->quiz_id)
                            <x-ui.button :href="route('quizzes.show', $post->quiz_id)">Abrir quiz</x-ui.button>
                        @endif
                        @if ($post->form_id && Route::has('forms.show'))
                            <x-ui.button :href="route('forms.show', $post->form_id)">{{ $canManage ? 'Abrir formulário' : (isset($answeredForms[$post->form_id]) ? 'Ver minhas respostas' : 'Responder formulário') }}</x-ui.button>
                        @endif
                        @if ($post->liveQuiz)
                            <x-ui.button :href="route('quizzes.live', $post->liveQuiz)">
                                {{ $post->liveQuiz->phase === \App\Models\LiveQuiz::FINISHED ? 'Ver resultado da partida' : ($canManage ? 'Abrir partida' : 'Entrar na partida') }}
                            </x-ui.button>
                        @endif
                        @if ($post->url)
                            <a class="btn-px btn-sm btn-secondary" href="{{ $post->url }}" target="_blank" rel="noopener noreferrer">Abrir link<span class="sr-only"> (abre em nova aba)</span></a>
                        @endif
                        @if ($post->file_path)
                            <a class="btn-px btn-sm btn-secondary max-w-full" href="{{ route('posts.attachment', $post) }}"><span class="truncate">Baixar {{ $post->file_name }}</span></a>
                        @endif
                    </div>
                @endif

                @if ($post->type->acceptsResponses())
                    <livewire:classrooms.participation :post="$post" :key="'participation-'.$post->id" />
                @endif

                <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t-2 border-noite/10 pt-3">
                    <div class="flex flex-wrap gap-1.5" role="group" aria-label="Reagir a {{ $post->title }}">
                        @foreach ($reactions as $key => $reaction)
                            <button
                                type="button"
                                class="reaction"
                                aria-pressed="{{ $ownReaction === $key ? 'true' : 'false' }}"
                                aria-label="{{ $reaction['label'] }}: {{ $totals->get($key, 0) }}"
                                title="{{ $reaction['label'] }}"
                                wire:click="react({{ $post->id }}, '{{ $key }}')"
                                wire:key="reaction-{{ $post->id }}-{{ $key }}"
                            >
                                <span class="reaction-emoji" aria-hidden="true">{{ $reaction['emoji'] }}</span>
                                <span class="reaction-label">{{ $reaction['label'] }}</span>
                                @if ($totals->get($key, 0) > 0)
                                    <span class="font-bold" aria-hidden="true">{{ $totals->get($key) }}</span>
                                @endif
                            </button>
                        @endforeach
                    </div>

                    @if ($canManage)
                        <div class="flex flex-wrap items-center gap-3">
                            <button type="button" class="btn-quiet text-sm" wire:click="togglePin({{ $post->id }})" wire:loading.attr="disabled" wire:target="togglePin({{ $post->id }})">
                                {{ $post->pinned_at ? 'Desafixar' : 'Fixar no topo' }}<span class="sr-only"> {{ $post->title }}</span>
                            </button>
                            @if ($post->form_id)
                                <a class="btn-quiet text-sm" href="{{ route('classrooms.show', [$classroom, 'aba' => 'formularios']) }}" wire:navigate>Gerenciar formulário</a>
                            @else
                            <x-ui.confirm title="Remover esta publicação?" label="Remover" action="removePost({{ $post->id }})">
                                <x-slot:trigger>
                                    <button type="button" class="btn-quiet text-sm text-erro">Remover<span class="sr-only"> {{ $post->title }}</span></button>
                                </x-slot:trigger>
                                @if ($post->type->acceptsResponses())
                                    A publicação e as respostas recebidas serão apagadas.
                                @else
                                    Ela some do mural e o arquivo é apagado.
                                @endif
                            </x-ui.confirm>
                            @endif
                        </div>
                    @endif
                </div>

                @if ($canManage)
                    @php
                        $viewerIds = $post->viewers->pluck('id');
                        $missing = $students->whereNotIn('id', $viewerIds);
                        $doubts = $post->likers->where('pivot.reaction', 'doubt');
                    @endphp
                    @if ($doubts->isNotEmpty())
                        <p class="mt-2 text-sm"><span class="font-semibold"><span aria-hidden="true">🤔</span> Com dúvida:</span> {{ $doubts->pluck('name')->sort()->implode(', ') }}</p>
                    @endif
                    <details class="mt-2 text-sm">
                        <summary class="cursor-pointer font-semibold">Visto por {{ $students->count() - $missing->count() }} de {{ $students->count() }}</summary>
                        @if ($missing->isEmpty())
                            <p class="mt-1">Toda a turma viu.</p>
                        @else
                            <p class="mt-1"><span class="font-semibold">Ainda não viram:</span> {{ $missing->pluck('name')->sort()->implode(', ') }}</p>
                        @endif
                    </details>
                @endif

                <livewire:classrooms.comments :post="$post" :key="'comments-'.$post->id" />
            </article>
        @endforeach
        <div>{{ $posts->links('components.ui.pagination') }}</div>
    @endif
</div>
