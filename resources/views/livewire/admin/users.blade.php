@use('App\Enums\UserRole')

<div>
    <x-ui.page-header title="Usuários" />

    <section @class(['setting-switch mb-5', 'setting-switch-on' => $emailConfirmation]) aria-labelledby="confirmacao-email">
        <x-pixel name="check" class="w-9 shrink-0" on-light />
        <div class="min-w-0 flex-1 basis-60">
            <h2 id="confirmacao-email" class="font-semibold">Confirmação de e-mail no cadastro</h2>
            <p class="text-sm" role="status">
                {{ $emailConfirmation
                    ? 'Ligada: quem cria conta precisa clicar no link que chega no e-mail antes de entrar.'
                    : 'Desligada: quem cria conta entra direto, sem receber e-mail.' }}
            </p>
        </div>
        <x-ui.button
            :variant="$emailConfirmation ? 'secondary' : 'primary'"
            wire:click="setEmailConfirmation({{ $emailConfirmation ? 'false' : 'true' }})"
            wire:loading.attr="disabled"
            wire:target="setEmailConfirmation"
        >{{ $emailConfirmation ? 'Desligar a confirmação' : 'Ligar a confirmação' }}</x-ui.button>
    </section>

    <section @class(['setting-switch mb-5', 'setting-switch-on' => $assistant]) aria-labelledby="ia-dos-professores">
        <x-pixel name="star" class="w-9 shrink-0" on-light />
        <div class="min-w-0 flex-1 basis-60">
            <h2 id="ia-dos-professores" class="font-semibold">IA dos professores</h2>
            <p class="text-sm" role="status">
                {{ $assistant
                    ? 'Ligada: o professor usa a IA para escrever e criar perguntas, e pode desligar a dele na engrenagem do menu.'
                    : 'Desligada: os botões de IA somem para todos os professores.' }}
                @if ($assistant && ! $assistantConnected)
                    Falta conectar a chave da OpenAI no servidor para os botões aparecerem.
                @endif
            </p>
        </div>
        <x-ui.button
            :variant="$assistant ? 'secondary' : 'primary'"
            wire:click="setAssistant({{ $assistant ? 'false' : 'true' }})"
            wire:loading.attr="disabled"
            wire:target="setAssistant"
        >{{ $assistant ? 'Desligar a IA' : 'Ligar a IA' }}</x-ui.button>
    </section>

    <div class="mb-5 flex flex-wrap items-end gap-4">
        <div class="w-full max-w-sm">
            <label for="busca" class="mb-1 block text-sm font-semibold">Buscar por nome, e-mail ou área</label>
            <input id="busca" type="search" class="field-input" wire:model.live.debounce.300ms="search">
        </div>
        <label class="flex items-center gap-2 pb-3 text-sm font-medium">
            <input type="checkbox" class="size-4 accent-azul" wire:model.live="neverAccessed">
            Só quem nunca acessou
        </label>
    </div>

    @error('role')
        <p class="alert mb-5" role="alert">{{ $message }}</p>
    @enderror

    <div class="card">
        @if ($users->isEmpty())
            <x-ui.empty title="Nada encontrado" />
        @else
            <ul class="divide-y-2 divide-noite/10">
                @foreach ($users as $user)
                    @php($editingArea = $areaUserId === $user->id)
                    <li class="py-2.5" wire:key="user-{{ $user->id }}">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="flex min-w-0 flex-1 basis-48 items-center gap-3">
                                <x-ui.avatar :name="$user->name" />
                                <div class="min-w-0">
                                    <a class="block truncate font-semibold text-azul underline underline-offset-2" href="{{ route('admin.users.show', $user) }}" wire:navigate>{{ $user->name }}</a>
                                    <p class="truncate text-sm text-noite/75">{{ $user->email }}</p>
                                    @unless ($user->hasVerifiedEmail())
                                        <p class="text-sm font-semibold text-erro">E-mail não confirmado</p>
                                    @endunless
                                    @if ($user->isTeacher())
                                        <p class="text-sm">
                                            @if ($user->teaching_area)
                                                Área: <span class="font-semibold">{{ $user->teaching_area }}</span>
                                            @else
                                                <span class="font-semibold text-erro">Área não informada</span>
                                            @endif
                                            @unless ($editingArea)
                                                · <button type="button" class="btn-quiet text-sm text-azul" wire:click="editArea({{ $user->id }})">{{ $user->teaching_area ? 'Trocar área' : 'Informar área' }}<span class="sr-only"> de {{ $user->name }}</span></button>
                                            @endunless
                                        </p>
                                    @endif
                                    <p class="text-sm text-noite/75">{{ $user->last_seen_at ? 'Acessou '.$user->last_seen_at->diffForHumans() : 'Nunca acessou' }}</p>
                                </div>
                            </div>
                            <div class="w-44">
                                @if ($user->is(auth()->user()))
                                    <p class="text-sm font-semibold">{{ $user->role->label() }} <span class="font-normal text-noite/75">(você)</span></p>
                                @else
                                    <label for="perfil-{{ $user->id }}" class="sr-only">Perfil de {{ $user->name }}</label>
                                    {{-- The key swaps the element after a change, so the select always shows the saved role. --}}
                                    <select
                                        id="perfil-{{ $user->id }}"
                                        class="field-input py-1.5"
                                        wire:change="changeRole({{ $user->id }}, $event.target.value)"
                                        wire:key="perfil-{{ $user->id }}-{{ $user->role->value }}-{{ $editingArea ? 'area' : 'salvo' }}"
                                    >
                                        @foreach ($roles as $role)
                                            {{-- The system has a single administrator: nobody else can be made one here. --}}
                                            @continue($role === UserRole::Admin && ! $user->isAdmin())
                                            <option value="{{ $role->value }}" @selected($editingArea ? $role === UserRole::Teacher : $user->role === $role) wire:key="role-{{ $user->id }}-{{ $role->value }}">{{ $role->label() }}</option>
                                        @endforeach
                                    </select>
                                @endif
                            </div>
                        </div>

                        @if ($editingArea)
                            <form wire:submit="saveArea" class="mt-3 flex flex-wrap items-end gap-3 bg-creme p-3">
                                <div class="min-w-0 flex-1 basis-64">
                                    <label for="area-{{ $user->id }}" class="mb-1 block text-sm font-semibold">Área em que {{ \Illuminate\Support\Str::words($user->name, 1, '') }} dá aula</label>
                                    <input
                                        id="area-{{ $user->id }}"
                                        type="text"
                                        class="field-input"
                                        maxlength="100"
                                        list="areas-sugeridas"
                                        placeholder="Informática, Redes, Gestão…"
                                        wire:model="area"
                                        @error('area') aria-invalid="true" aria-describedby="area-erro" @enderror
                                    >
                                    <datalist id="areas-sugeridas">
                                        @foreach ($areaSuggestions as $suggestion)
                                            <option value="{{ $suggestion }}"></option>
                                        @endforeach
                                    </datalist>
                                    @error('area')
                                        <p id="area-erro" class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p>
                                    @else
                                        <p class="mt-1 text-sm text-noite/75">Escreva ou escolha uma área já usada. Ela aparece no relatório de participação.</p>
                                    @enderror
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="saveArea">{{ $user->isTeacher() ? 'Salvar área' : 'Tornar professor' }}</x-ui.button>
                                    <x-ui.button variant="secondary" wire:click="closeArea">Cancelar</x-ui.button>
                                </div>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
            <div class="mt-3">{{ $users->links('components.ui.pagination') }}</div>
        @endif
    </div>
</div>
