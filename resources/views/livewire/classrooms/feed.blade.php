<div class="grid grid-cols-1 gap-5" x-data="muralLinks" x-on:hashchange.window="openLinkedPost()">
    @error('classroom')
        <p class="alert" role="alert">{{ $message }}</p>
    @enderror

    @if ($canManage && $classroom->isActive())
        @if ($composing)
            @php
                $tipWithAi = $aiAvailable && $type === 'tip';
                $fileFirst = $aiAvailable && $aiFromFile && ! $tipWithAi;
            @endphp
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
                    @error('type') <p class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p> @enderror
                </fieldset>

                @if ($tipWithAi)
                    @include('livewire.classrooms.feed-tip')
                @elseif ($fileFirst)
                    @include('livewire.classrooms.feed-attachment')
                @endif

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

                @if ($asksDueDate)
                    <x-ui.input name="dueOn" label="Entrega (opcional)" type="date" />
                @endif

                <fieldset class="sm:col-span-2">
                    <legend class="mb-1 block text-sm font-semibold">É uma atividade?</legend>
                    <label class="flex items-start gap-2">
                        <input type="checkbox" class="mt-1 size-4 shrink-0 accent-azul" wire:model.live="countsAsActivity" aria-describedby="countsAsActivity-ajuda">
                        <span>Contar como atividade</span>
                    </label>
                    <p id="countsAsActivity-ajuda" class="mt-1 text-sm text-noite/75" aria-live="polite">
                        {{ $countsAsActivity
                            ? 'Entra nas "Atividades feitas" do aluno, que marca quando terminar. Você vê quem já fez.'
                            : 'Fica no mural só para ler: não entra no progresso dos alunos.' }}
                    </p>
                </fieldset>

                <div class="sm:col-span-2"><x-ui.input name="url" label="{{ $type === 'link' ? 'Link' : 'Link (opcional)' }}" type="url" placeholder="https://" /></div>

                @unless ($fileFirst)
                    @include('livewire.classrooms.feed-attachment')
                @endunless

                <fieldset class="sm:col-span-2">
                    <legend class="mb-1 block text-sm font-semibold">Vale SenaCoin?</legend>
                    <label class="flex items-start gap-2">
                        <input type="checkbox" class="mt-1 size-4 shrink-0 accent-azul" wire:model.live="rewardInteraction">
                        <span>Quem curtir e comentar esta publicação ganha SenaCoins na lojinha</span>
                    </label>
                    @if ($rewardInteraction)
                        <div class="mt-2 flex flex-wrap items-center gap-2">
                            <label for="interactionPoints" class="text-sm font-semibold">SenaCoins</label>
                            <input id="interactionPoints" type="number" min="1" max="1000" inputmode="numeric" class="field-input w-24 font-marca text-lg font-bold tabular-nums" wire:model="interactionPoints" @error('interactionPoints') aria-invalid="true" aria-describedby="interactionPoints-erro" @enderror>
                            <span class="text-sm text-noite/75">Cada aluno ganha uma vez, depois de curtir e comentar.</span>
                        </div>
                        @error('interactionPoints')
                            <p id="interactionPoints-erro" class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p>
                        @enderror
                    @endif
                </fieldset>

                <div class="flex flex-wrap gap-3 sm:col-span-2">
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="attachment,publish,enrichWithAi,draftFromFile,draftTip">Publicar</x-ui.button>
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
                    <x-ui.button wire:click="compose">Nova publicação</x-ui.button>
                    @if ($aiAvailable)
                        <button type="button" class="ai-button" wire:click="composeTip"><span aria-hidden="true">✨</span> Dica da matéria com IA</button>
                        <button type="button" class="ai-button" wire:click="compose(true)"><span aria-hidden="true">✨</span> Post com IA a partir de arquivo</button>
                    @endif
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
        <div class="mural-filters">
            @if ($subjects->isNotEmpty())
                <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Filtrar por matéria">
                    <button type="button" class="chip" aria-pressed="{{ $filterSubject === 0 ? 'true' : 'false' }}" wire:click="$set('filterSubject', 0)">Todas</button>
                    @foreach ($subjects as $subject)
                        <button type="button" class="chip" aria-pressed="{{ $filterSubject === $subject->id ? 'true' : 'false' }}" wire:click="$set('filterSubject', {{ $subject->id }})" wire:key="subject-{{ $subject->id }}">{{ $subject->name }}</button>
                    @endforeach
                </div>
            @endif

            @if ($canManage)
                <details class="subject-manager">
                    <summary class="btn-quiet text-sm">Organizar matérias</summary>
                    <div class="card mt-2 py-3">
                        <p class="text-sm">Matérias viram filtros no mural, para a turma achar o conteúdo mais rápido.</p>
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
                    </div>
                </details>
            @endif
        </div>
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
            <article id="post-{{ $post->id }}" tabindex="-1" @class(['card post scroll-mt-20', 'post-pinned' => $post->pinned_at]) x-bind:class="linked === {{ $post->id }} && 'post-linked'" wire:key="post-{{ $post->id }}" @if ($loop->first) data-tour="mural-post" @endif>
                <header class="post-head">
                    <x-pixel :name="$post->type->sprite()" class="post-sprite" on-light />
                    <div class="min-w-0 flex-1">
                        <p class="post-meta">
                            @if ($post->pinned_at)
                                <span class="post-pin"><span aria-hidden="true">📌</span> Fixado</span>
                            @endif
                            <span>{{ $post->liveQuiz?->isQuestionGame() ? 'Se Pergunta' : $post->type->label() }}</span>
                            @if ($post->counts_as_activity)
                                <span class="post-counts">Conta como atividade</span>
                            @endif
                            @if ($post->subject)
                                <span>{{ $post->subject->name }}</span>
                            @endif
                            <span>{{ $post->author?->name ?? 'Professor' }}</span>
                            <time datetime="{{ $post->created_at->toIso8601String() }}">{{ $post->created_at->diffForHumans() }}</time>
                        </p>
                        <h2 id="post-titulo-{{ $post->id }}" class="mt-0.5 wrap-anywhere font-marca text-lg font-semibold leading-snug text-azul">{{ $post->title }}</h2>
                    </div>

                    <x-accessibility.listen :target="'post-titulo-'.$post->id.' post-texto-'.$post->id.' post-entrega-'.$post->id" :label="$post->title" />

                    @if ($canManage)
                        <div class="post-menu" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape="if (open && ! $event.target.closest('dialog')) { open = false; $refs.options.focus() }">
                            <button type="button" class="post-menu-button" x-ref="options" x-on:click="open = ! open" x-bind:aria-expanded="open ? 'true' : 'false'" aria-expanded="false">
                                <span aria-hidden="true">⋯</span><span class="sr-only">Opções de {{ $post->title }}</span>
                            </button>
                            <div class="post-menu-panel" x-show="open" x-cloak x-transition.opacity.duration.100ms>
                                <button type="button" class="post-menu-item" x-on:click="open = false; $refs.options.focus(); $copyLink('{{ $post->shareUrl() }}')">
                                    Copiar link<span class="sr-only"> de {{ $post->title }}</span>
                                </button>
                                <button type="button" class="post-menu-item" wire:click="togglePin({{ $post->id }})" wire:loading.attr="disabled" wire:target="togglePin({{ $post->id }})">
                                    {{ $post->pinned_at ? 'Desafixar' : 'Fixar no topo' }}<span class="sr-only"> {{ $post->title }}</span>
                                </button>
                                @if ($post->type->canCountAsActivity())
                                    <button type="button" class="post-menu-item" wire:click="toggleActivity({{ $post->id }})" wire:loading.attr="disabled" wire:target="toggleActivity({{ $post->id }})" x-on:click="open = false">
                                        {{ $post->counts_as_activity ? 'Não contar como atividade' : 'Contar como atividade' }}<span class="sr-only">: {{ $post->title }}</span>
                                    </button>
                                @endif
                                @if ($post->form_id)
                                    <a class="post-menu-item" href="{{ route('classrooms.show', [$classroom, 'aba' => 'formularios']) }}" wire:navigate>Gerenciar formulário</a>
                                @else
                                    <x-ui.confirm title="Remover esta publicação?" label="Remover" action="removePost({{ $post->id }})">
                                        <x-slot:trigger>
                                            <button type="button" class="post-menu-item text-erro">Remover<span class="sr-only"> {{ $post->title }}</span></button>
                                        </x-slot:trigger>
                                        @if ($post->type->participation())
                                            A publicação e as respostas recebidas serão apagadas.
                                        @elseif ($post->isCheckedOffByStudent())
                                            Ela some do mural e do progresso dos alunos, e o arquivo é apagado.
                                        @else
                                            Ela some do mural e o arquivo é apagado.
                                        @endif
                                    </x-ui.confirm>
                                @endif
                            </div>
                        </div>
                    @endif
                </header>

                @if ($post->body)
                    <p id="post-texto-{{ $post->id }}" class="post-body mt-3 whitespace-pre-line wrap-anywhere">{{ $post->body }}</p>
                @endif

                @if ($post->due_on)
                    <p id="post-entrega-{{ $post->id }}" class="post-due"><span aria-hidden="true">📅</span> Entrega até {{ $post->due_on->format('d/m/Y') }}</p>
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

                @if ($post->type->participation())
                    <livewire:dynamic-component :is="$post->type->participation()" :post="$post" :key="'participation-'.$post->id" />
                @endif

                @if ($isStudent && $post->isCheckedOffByStudent())
                    @include('livewire.classrooms.feed-done')
                @endif

                <div class="post-foot">
                    <div class="flex flex-wrap gap-1" role="group" aria-label="Reagir a {{ $post->title }}">
                        @foreach ($reactions as $key => $reaction)
                            <button
                                type="button"
                                class="reaction"
                                aria-pressed="{{ $ownReaction === $key ? 'true' : 'false' }}"
                                aria-label="{{ $reaction['label'] }}: {{ $totals->get($key, 0) }}"
                                title="{{ $reaction['label'] }}"
                                data-sfx="pop"
                                @disabled(! $classroom->isActive())
                                wire:click="react({{ $post->id }}, '{{ $key }}')"
                                wire:key="reaction-{{ $post->id }}-{{ $key }}"
                            >
                                <span class="reaction-emoji" aria-hidden="true">{{ $reaction['emoji'] }}</span>
                                @if ($totals->get($key, 0) > 0)
                                    <span class="reaction-count" aria-hidden="true">{{ $totals->get($key) }}</span>
                                @endif
                            </button>
                        @endforeach
                    </div>

                    @if ($post->interaction_points > 0)
                        @if (isset($rewardedPosts[$post->id]))
                            <span class="points-pill points-pill-done"><span aria-hidden="true">✓</span> +{{ $rewardedPosts[$post->id] }} {{ $rewardedPosts[$post->id] === 1 ? 'SenaCoin ganho' : 'SenaCoins ganhos' }}</span>
                        @else
                            <span class="points-pill points-pill-small">
                                <x-pixel name="coin" class="w-4 shrink-0" />
                                {{ $canManage ? 'Vale' : 'Curta e comente:' }} +{{ $post->interaction_points }} {{ $post->interaction_points === 1 ? 'SenaCoin' : 'SenaCoins' }}
                            </span>
                        @endif
                    @endif
                </div>

                @if ($canManage && $post->isCheckedOffByStudent())
                    @include('livewire.classrooms.feed-done')
                @endif

                @if ($canManage)
                    @php
                        $missing = $students->whereNotIn('id', $post->viewers->pluck('id'));
                        $doubts = $post->likers->where('pivot.reaction', 'doubt');
                    @endphp
                    <details class="post-seen">
                        <summary>
                            Visto por {{ $students->count() - $missing->count() }} de {{ $students->count() }}
                            @if ($doubts->isNotEmpty())
                                <span class="post-seen-doubt"><span aria-hidden="true">🤔</span> {{ $doubts->count() === 1 ? '1 com dúvida' : $doubts->count().' com dúvida' }}</span>
                            @endif
                        </summary>
                        <div class="mt-1 grid gap-1">
                            @if ($doubts->isNotEmpty())
                                <p><span class="font-semibold">Com dúvida:</span> {{ $doubts->pluck('name')->sort()->implode(', ') }}</p>
                            @endif
                            @if ($missing->isEmpty())
                                <p>Toda a turma viu.</p>
                            @else
                                <p><span class="font-semibold">Ainda não viram:</span> {{ $missing->pluck('name')->sort()->implode(', ') }}</p>
                            @endif
                        </div>
                    </details>
                @endif

                <livewire:classrooms.comments :post="$post" :key="'comments-'.$post->id" />
            </article>
        @endforeach
        <div>{{ $posts->links('components.ui.pagination') }}</div>
    @endif
</div>
