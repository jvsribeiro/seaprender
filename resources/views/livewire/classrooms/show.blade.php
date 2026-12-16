<x-classroom-theme :theme="$theme" class="classroom-surface">
    <x-ui.breadcrumbs :title="$classroom->name" :items="['Turmas' => route('classrooms.index')]" />

    <x-ui.hero :title="$classroom->name" :subtitle="$classroom->course.' · '.$classroom->curricular_unit" :pixel="false" :theme="$theme">
        <div class="flex flex-wrap items-center gap-3">
            @unless ($classroom->isActive())
                <x-ui.badge tone="muted">{{ $classroom->status->label() }}</x-ui.badge>
            @endunless
            @if ($canManage && $classroom->isActive())
                <x-ui.button class="inline-flex items-center gap-2" x-data x-on:click="$dispatch('open-give-points')" data-tour="give-points"><x-pixel name="coin" class="w-5 shrink-0" /> Dar SenaCoins</x-ui.button>
            @endif
            @if ($canManage)
                <x-ui.button variant="secondary" :href="route('classrooms.edit', $classroom)">Editar</x-ui.button>
            @endif
            @if ($canOversee)
                <x-ui.confirm
                    :title="$classroom->isActive() ? 'Encerrar esta turma?' : 'Reabrir esta turma?'"
                    :label="$classroom->isActive() ? 'Encerrar turma' : 'Reabrir turma'"
                    action="toggleArchived"
                >
                    <x-slot:trigger>
                        <x-ui.button variant="secondary">{{ $classroom->isActive() ? 'Encerrar turma' : 'Reabrir turma' }}</x-ui.button>
                    </x-slot:trigger>
                    {{ $classroom->isActive()
                        ? 'Os alunos continuam vendo o mural, as atividades e os SenaCoins, mas ninguém publica, responde nem resgata. O código de entrada para de funcionar. Dá para reabrir depois.'
                        : 'Os alunos voltam a responder, comentar e resgatar, e o código de entrada volta a funcionar.' }}
                </x-ui.confirm>
                @unless ($classroom->isActive())
                    <div x-data class="contents">
                        <x-ui.button variant="danger" x-on:click="$refs.excluirTurma.showModal()">Excluir de vez</x-ui.button>
                        <dialog x-ref="excluirTurma" class="modal" aria-labelledby="excluir-turma-titulo" wire:ignore.self>
                            <h2 id="excluir-turma-titulo" class="font-marca text-xl font-semibold text-erro">Excluir a turma de vez?</h2>
                            <p class="mt-2">Isso apaga o mural, os arquivos, os quizzes, os formulários, as partidas, os SenaCoins, a lojinha e as matrículas. Não dá para desfazer.</p>
                            <form wire:submit="deleteClassroom" class="mt-4 grid gap-3">
                                <div>
                                    <label for="deleteConfirmation" class="mb-1 block text-sm font-semibold">Para confirmar, digite o nome da turma: <span class="wrap-anywhere">{{ $classroom->name }}</span></label>
                                    <input id="deleteConfirmation" type="text" class="field-input" autocomplete="off" wire:model="deleteConfirmation" @error('deleteConfirmation') aria-invalid="true" aria-describedby="deleteConfirmation-erro" @enderror>
                                    @error('deleteConfirmation')
                                        <p id="deleteConfirmation-erro" class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p>
                                    @enderror
                                </div>
                                <div class="flex flex-wrap justify-end gap-3">
                                    <x-ui.button variant="secondary" x-on:click="$refs.excluirTurma.close()">Cancelar</x-ui.button>
                                    <x-ui.button type="submit" variant="danger" wire:loading.attr="disabled" wire:target="deleteClassroom">Excluir de vez</x-ui.button>
                                </div>
                            </form>
                        </dialog>
                    </div>
                @endunless
            @endif
        </div>
    </x-ui.hero>

    @unless ($classroom->isActive())
        <div class="closed-banner mt-5" role="status">
            <x-pixel name="scroll" class="w-8 shrink-0" on-light />
            <p>
                <strong>Turma encerrada.</strong>
                @if ($canOversee)
                    Os alunos ainda veem o mural, as atividades e os SenaCoins, mas ninguém publica, responde nem resgata. Reabra para voltar a usar ou exclua de vez.
                @else
                    Você ainda pode ver o mural, as suas atividades e os seus SenaCoins, mas não dá mais para responder, comentar nem resgatar.
                @endif
            </p>
        </div>
    @endunless

    @error('classroom')
        <p class="alert mt-5" role="alert">{{ $message }}</p>
    @enderror

    <livewire:classrooms.live-notice :classroom="$classroom" :key="'live-notice-'.$classroom->id" />

    @php
        $tabIcons = ['mural' => 'book', 'progresso' => 'trophy', 'quizzes' => 'check', 'formularios' => 'clipboard', 'se-pergunta' => 'star', 'loja' => 'coin', 'ferramentas' => 'chest', 'aprovacao' => 'user-check', 'alunos' => 'users', 'acessos' => 'eye', 'auditoria' => 'scroll'];
        $showSidebar = in_array($activeTab, ['mural', 'quizzes', 'aprovacao', 'alunos'], true);
    @endphp
    <nav class="tabs mt-6" aria-label="Seções da turma" x-data x-init="let tab = $el.querySelector('[aria-current]'); if (tab) $el.scrollLeft += tab.getBoundingClientRect().left - $el.getBoundingClientRect().left - 16">
        @foreach ($tabs as $key => $label)
            <button type="button" class="tab inline-flex items-center gap-2 px-3" wire:click="$set('tab', '{{ $key }}')" wire:key="tab-{{ $key }}" data-tour="tab-{{ $key }}" @if ($activeTab === $key) aria-current="page" @endif>
                <x-pixel :name="$tabIcons[$key]" :palette="['w' => 'currentColor']" class="size-5 shrink-0" />
                {{ $label }}
                @if ($key === 'aprovacao' && $pendingCount > 0)
                    <span class="rounded-full bg-pessego px-2 py-0.5 text-xs font-bold text-noite">{{ $pendingCount }}<span class="sr-only"> {{ $pendingCount === 1 ? 'pedido esperando' : 'pedidos esperando' }}</span></span>
                @endif
            </button>
        @endforeach
    </nav>

    <div @class(['mt-5 grid grid-cols-1 gap-5', 'xl:grid-cols-[minmax(0,1fr)_20rem]' => $showSidebar])>
        <div class="grid min-w-0 grid-cols-1 content-start gap-5">
            @if ($activeTab === 'mural')
                @if ($canManage && $classroom->isActive())
                    <x-ui.card class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <div>
                            <p class="font-marca font-semibold text-azul">Ferramentas para a aula de hoje</p>
                            <p class="text-sm">Quiz ao vivo, votação, nuvem de palavras, cartões de revisão, sorteio e mais.</p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <x-ui.button wire:click="$set('tab', 'ferramentas')">Abrir ferramentas</x-ui.button>
                            <x-ui.button variant="secondary" wire:click="$set('tab', 'se-pergunta')">Se Pergunta</x-ui.button>
                        </div>
                    </x-ui.card>
                @endif
                <livewire:classrooms.feed :classroom="$classroom" :key="'feed-'.$classroom->id" />
            @elseif ($activeTab === 'quizzes')
                <livewire:quizzes.index :classroom="$classroom" :key="'quizzes-'.$classroom->id" />
            @elseif ($activeTab === 'formularios')
                <livewire:forms.index :classroom="$classroom" :key="'forms-'.$classroom->id" />
            @elseif ($activeTab === 'se-pergunta')
                <livewire:question-games.library :classroom="$classroom" :key="'question-games-'.$classroom->id" />
            @elseif ($activeTab === 'progresso')
                <livewire:classrooms.progress :classroom="$classroom" :key="'progress-'.$classroom->id" />
            @elseif ($activeTab === 'loja')
                <livewire:classrooms.shop :classroom="$classroom" :key="'shop-'.$classroom->id" />
            @elseif ($activeTab === 'ferramentas')
                <livewire:classrooms.tools :classroom="$classroom" :key="'tools-'.$classroom->id" />
            @elseif ($activeTab === 'acessos')
                <livewire:classrooms.access-report :classroom="$classroom" :key="'access-'.$classroom->id" />
            @elseif ($activeTab === 'auditoria')
                <livewire:classrooms.audit :classroom="$classroom" :key="'audit-'.$classroom->id" />
            @elseif ($activeTab === 'aprovacao')
                <x-ui.card>
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0 flex-1 basis-64">
                            <h2 class="font-marca text-xl font-semibold text-azul">Pedidos para entrar</h2>
                            <p class="mt-1 text-sm">Quem digita o código ou abre o link de convite aparece aqui. O aluno só vê o mural e as atividades depois que você aprova.</p>
                        </div>
                        @if ($classroom->isActive() && $requests->total() > 1)
                            <x-ui.confirm title="Aprovar todos os pedidos?" label="Aprovar todos" action="approveAll">
                                <x-slot:trigger>
                                    <x-ui.button variant="secondary">Aprovar todos ({{ $requests->total() }})</x-ui.button>
                                </x-slot:trigger>
                                Os {{ $requests->total() }} alunos da lista passam a ver o mural e as atividades da turma.
                            </x-ui.confirm>
                        @endif
                    </div>
                    @unless ($classroom->isActive())
                        <p class="alert mt-3">Reative a turma para analisar os pedidos.</p>
                    @endunless
                    @if ($requests->isEmpty())
                        <x-ui.empty title="Nenhum pedido esperando" sprite="user-check">
                            Mostre o código da turma na aula ou mande o link de convite. Os pedidos chegam aqui e no sininho.
                        </x-ui.empty>
                    @else
                        <ul class="mt-3 divide-y-2 divide-noite/10">
                            @foreach ($requests as $request)
                                <li class="flex flex-wrap items-center justify-between gap-3 py-3" wire:key="pending-enrollment-{{ $request->id }}">
                                    <div class="flex min-w-0 flex-1 basis-48 items-center gap-3">
                                        <x-ui.avatar :name="$request->user->name" />
                                        <div class="min-w-0">
                                            <p class="wrap-anywhere font-semibold">{{ $request->user->name }}</p>
                                            <p class="break-all text-sm text-noite/75">{{ $request->user->email }}</p>
                                            <p class="text-sm text-noite/75">Pediu {{ $request->created_at->diffForHumans() }}</p>
                                        </div>
                                    </div>
                                    @if ($classroom->isActive())
                                        <div class="flex flex-wrap gap-2">
                                            <x-ui.button wire:click="reviewEnrollment({{ $request->id }}, true)" wire:loading.attr="disabled" wire:target="reviewEnrollment,approveAll">Aprovar<span class="sr-only"> {{ $request->user->name }}</span></x-ui.button>
                                            <x-ui.button variant="secondary" wire:click="reviewEnrollment({{ $request->id }}, false)" wire:loading.attr="disabled" wire:target="reviewEnrollment,approveAll">Recusar<span class="sr-only"> {{ $request->user->name }}</span></x-ui.button>
                                        </div>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                        <div class="mt-3">{{ $requests->links('components.ui.pagination') }}</div>
                    @endif
                </x-ui.card>

                @if ($rejectedRequests->isNotEmpty())
                    <x-ui.card title="Pedidos recusados">
                        <p class="mt-1 text-sm">Recusou por engano? Aprove aqui e o aluno entra na turma.</p>
                        <ul class="mt-3 divide-y-2 divide-noite/10">
                            @foreach ($rejectedRequests as $request)
                                <li class="flex flex-wrap items-center justify-between gap-3 py-3" wire:key="rejected-enrollment-{{ $request->id }}">
                                    <div class="min-w-0 flex-1 basis-48">
                                        <p class="wrap-anywhere font-semibold">{{ $request->user->name }}</p>
                                        <p class="break-all text-sm text-noite/75">{{ $request->user->email }} · recusado {{ $request->updated_at->diffForHumans() }}</p>
                                    </div>
                                    @if ($classroom->isActive())
                                        <x-ui.button variant="secondary" wire:click="reviewEnrollment({{ $request->id }}, true)" wire:loading.attr="disabled" wire:target="reviewEnrollment,approveAll">Aprovar mesmo assim<span class="sr-only"> {{ $request->user->name }}</span></x-ui.button>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                        <div class="mt-3">{{ $rejectedRequests->links('components.ui.pagination') }}</div>
                    </x-ui.card>
                @endif
            @else
                <x-ui.card>
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <h2 class="font-marca text-xl font-semibold text-azul">Alunos matriculados</h2>
                        @if ($enrollments->total() > 0)
                            <p class="font-semibold">{{ $enrollments->total() }} {{ $enrollments->total() === 1 ? 'aluno' : 'alunos' }}</p>
                        @endif
                    </div>
                    @if ($enrollments->isEmpty())
                        <x-ui.empty title="Ninguém matriculado ainda" sprite="coin">
                            @if ($canManage)
                                Mostre o código da turma na aula ou adicione os alunos abaixo.
                            @endif
                        </x-ui.empty>
                    @else
                        <p class="mt-1 text-sm">A barra mostra quantas atividades cada aluno já concluiu. Em "Ver desempenho" você vê o que o aluno fez e de onde vieram os SenaCoins dele.</p>
                        <ul class="roster mt-3">
                            @foreach ($enrollments as $enrollment)
                                <li class="roster-row" wire:key="enrollment-{{ $enrollment->id }}">
                                    <x-ui.avatar :name="$enrollment->user->name" />
                                    <div class="min-w-0">
                                        <p class="roster-name">{{ $enrollment->user->name }}</p>
                                        <p class="roster-email">{{ $enrollment->user->email }}</p>
                                    </div>
                                    <x-classroom-progress-meter class="roster-meter" :student="$enrollment->user" :totals="$progressTotals" />
                                    <div class="roster-actions">
                                        @if ($canManage && $classroom->isActive())
                                            <button type="button" class="btn-quiet text-sm font-semibold" x-data x-on:click="$dispatch('open-give-points'); $wire.dispatch('give-points-to', { studentId: {{ $enrollment->user->id }} })">Dar SenaCoins<span class="sr-only"> para {{ $enrollment->user->name }}</span></button>
                                        @endif
                                        <a class="btn-quiet text-sm font-semibold" href="{{ route('classrooms.show', [$classroom, 'aba' => 'progresso', 'aluno' => $enrollment->user->id]) }}" wire:navigate>Ver desempenho<span class="sr-only"> de {{ $enrollment->user->name }}</span></a>
                                        @if (! $canManage)
                                            <a class="btn-quiet text-sm" href="{{ route('admin.users.show', $enrollment->user) }}" wire:navigate>Conta<span class="sr-only"> de {{ $enrollment->user->name }}</span></a>
                                        @elseif ($enrollment->user->studies_with_other_teachers)
                                            <span class="text-sm text-noite/75">Senha pela administração<span class="sr-only">: {{ $enrollment->user->name }} também estuda com outros professores</span></span>
                                        @else
                                            <x-ui.confirm title="Gerar senha temporária?" label="Gerar senha" action="resetStudentPassword({{ $enrollment->id }})">
                                                <x-slot:trigger>
                                                    <button type="button" class="btn-quiet text-sm">Nova senha<span class="sr-only"> para {{ $enrollment->user->name }}</span></button>
                                                </x-slot:trigger>
                                                A senha atual de {{ $enrollment->user->name }} para de funcionar.
                                            </x-ui.confirm>
                                        @endif
                                        @if ($canManage)
                                            <x-ui.confirm title="Remover da turma?" label="Remover" action="removeStudent({{ $enrollment->id }})">
                                                <x-slot:trigger>
                                                    <button type="button" class="btn-quiet text-sm text-erro">Remover<span class="sr-only"> {{ $enrollment->user->name }}</span></button>
                                                </x-slot:trigger>
                                                {{ $enrollment->user->name }} perde o acesso a esta turma e não consegue voltar com o código.
                                            </x-ui.confirm>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                        <div class="mt-3">{{ $enrollments->links('components.ui.pagination') }}</div>
                    @endif
                </x-ui.card>

                @if ($canManage && $classroom->isActive())
                    <x-ui.card title="Adicionar aluno">
                        <p class="mt-1 text-sm">Matricule direto pelo e-mail: o aluno entra já aprovado, sem código. Quem ainda não tem conta define a senha em "Esqueci a senha".</p>
                        <form wire:submit="addStudent" class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-start">
                            <x-ui.input name="studentName" label="Nome" autocomplete="off" />
                            <x-ui.input name="studentEmail" label="E-mail" type="email" autocomplete="off" />
                            <x-ui.button type="submit" class="sm:mt-6">Adicionar</x-ui.button>
                        </form>
                    </x-ui.card>

                    <x-ui.card title="Importar CSV">
                        <p class="mt-1 text-sm">Os alunos importados já entram com a matrícula aprovada. Use as colunas <code class="font-semibold">nome</code> e <code class="font-semibold">email</code>, até 200 alunos. Quem ainda não tem conta define a senha em "Esqueci a senha".</p>
                        <form wire:submit="importStudents" class="mt-3 flex flex-wrap items-start gap-3">
                            <div class="min-w-56 flex-1">
                                <label for="csv" class="sr-only">Arquivo CSV</label>
                                <input id="csv" type="file" accept=".csv,text/csv" class="field-input" wire:model="csv" @error('csv') aria-invalid="true" aria-describedby="csv-erro" @enderror>
                                <p wire:loading wire:target="csv" class="mt-1 text-sm">Enviando arquivo…</p>
                                @error('csv')
                                    <p id="csv-erro" class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p>
                                @enderror
                            </div>
                            <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="csv,importStudents">Importar</x-ui.button>
                        </form>

                        @if ($importResult)
                            <div class="mt-4 bg-creme p-3 text-sm" role="status">
                                <p class="font-semibold">{{ $importResult['enrolled'] }} matriculados · {{ $importResult['skipped'] }} já estavam na turma · {{ count($importResult['errors']) }} com erro</p>
                                @if ($importResult['errors'])
                                    <ul class="mt-2 grid gap-1">
                                        @foreach ($importResult['errors'] as $error)
                                            <li wire:key="import-error-{{ $loop->index }}">{{ $error }}</li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>
                        @endif
                    </x-ui.card>
                @endif
            @endif
        </div>

        @if ($showSidebar)
            <div class="grid content-start gap-5">
                @if ($canManage && $classroom->isActive())
                    <x-ui.card
                        title="Código da turma"
                        data-tour="classroom-code"
                        x-data="{
                            copied: false,
                            async copy() {
                                $refs.link.select();
                                try {
                                    await navigator.clipboard.writeText($refs.link.value);
                                } catch {
                                    document.execCommand('copy');
                                }
                                this.copied = true;
                                setTimeout(() => this.copied = false, 2000);
                            },
                        }"
                    >
                        <p class="mt-1 text-sm">O aluno digita este código em "Procurar turmas" e você aprova a entrada na aba Aprovação de alunos.</p>
                        <p class="mt-2 text-sm font-semibold">{{ $classroom->is_public ? 'Turma pública: aparece na busca dos alunos.' : 'Turma privada: só encontra quem tem o código.' }}
                            <a class="font-normal text-azul underline underline-offset-2" href="{{ route('classrooms.edit', $classroom) }}" wire:navigate>Mudar</a>
                        </p>
                        <p class="ticket mt-3">{{ $classroom->enrollment_code }}</p>
                        <div class="mt-3" x-data>
                            <x-ui.button variant="secondary" x-on:click="$refs.projetar.showModal()">Mostrar em tela grande</x-ui.button>
                            <dialog x-ref="projetar" class="modal code-screen" aria-label="Código da turma em tela grande">
                                <p class="font-marca text-xl font-semibold text-azul">{{ $classroom->name }}</p>
                                <p class="mt-1">Abra "Procurar turmas" e digite o código. Depois é só esperar o professor aprovar.</p>
                                <p class="code-screen-code">{{ $classroom->enrollment_code }}</p>
                                <form method="dialog" class="mt-4"><button class="btn-px btn-sm btn-secondary">Fechar</button></form>
                            </dialog>
                        </div>
                        <label for="link-convite" class="mt-4 block text-sm font-semibold">Link de convite (já leva o código)</label>
                        <input id="link-convite" x-ref="link" type="text" readonly class="field-input" value="{{ route('invite', $classroom->enrollment_code) }}">
                        <div class="mt-3 flex flex-wrap items-center gap-3">
                            <x-ui.button x-on:click="copy" x-text="copied ? 'Copiado!' : 'Copiar link'">Copiar link</x-ui.button>
                            <x-ui.confirm title="Gerar um novo código?" label="Trocar código" action="regenerateCode">
                                <x-slot:trigger>
                                    <button type="button" class="btn-quiet text-sm">Trocar código</button>
                                </x-slot:trigger>
                                O código e o link atuais param de funcionar.
                            </x-ui.confirm>
                        </div>
                    </x-ui.card>
                @endif

                <x-ui.card title="Dados da turma">
                    <dl class="mt-2 grid gap-2 text-sm">
                        <div><dt class="font-semibold">Situação</dt><dd>{{ $classroom->status->label() }}</dd></div>
                        <div><dt class="font-semibold">Professor</dt><dd>{{ $classroom->teacher->name }}</dd></div>
                        <div><dt class="font-semibold">Período</dt><dd>{{ $classroom->period }}</dd></div>
                        <div><dt class="font-semibold">Tema</dt><dd>{{ $theme['label'] }}</dd></div>
                        <div><dt class="font-semibold">Datas</dt><dd>{{ $classroom->starts_on->format('d/m/Y') }} a {{ $classroom->ends_on->format('d/m/Y') }}</dd></div>
                    </dl>
                </x-ui.card>
            </div>
        @endif
    </div>

    @if ($canManage && $classroom->isActive())
        {{-- One dialog for the whole page: the hero button, the shop and each student open it. --}}
        <dialog class="modal modal-wide" aria-labelledby="give-points-dialog-title" x-data x-on:open-give-points.window="$el.showModal()" wire:ignore.self>
            <div class="mb-2 flex items-start justify-between gap-3">
                <h2 id="give-points-dialog-title" class="flex items-center gap-2 font-marca text-xl font-semibold text-azul"><x-pixel name="coin" class="w-6" /> Dar SenaCoins</h2>
                <form method="dialog"><button type="submit" class="btn-px btn-sm btn-secondary">Fechar</button></form>
            </div>
            <livewire:classrooms.give-points :classroom="$classroom" :key="'give-points-'.$classroom->id" />
        </dialog>
    @endif

    @if ($temporaryPassword)
        <x-ui.temporary-password :password="$temporaryPassword" :owner="$temporaryPasswordOwner" />
    @endif
</x-classroom-theme>
