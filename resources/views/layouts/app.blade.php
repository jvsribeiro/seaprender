<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ isset($title) ? "{$title} | ZeraFase" : 'ZeraFase' }}</title>
    <meta name="theme-color" content="#004C94">
    <link rel="icon" href="{{ asset('images/logo-icon.png') }}" type="image/png">
    <x-accessibility.head />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="app-bg font-sans text-noite antialiased">
    @php($pageTour = \App\Support\GuidedTours::forRoute(auth()->user(), request()->route()?->getName()))
    <a href="#conteudo" class="sr-only focus:not-sr-only focus:absolute focus:left-3 focus:top-3 focus:z-50 focus:bg-white focus:p-3 focus:font-semibold">Pular para o conteúdo</a>

    <div class="app-shell min-h-dvh lg:grid lg:grid-cols-[16rem_minmax(0,1fr)] lg:grid-rows-[auto_minmax(0,1fr)]" x-data="{ menu: false }">
        <header class="app-topbar lg:col-start-2 lg:row-start-1">
            <a href="{{ route('dashboard') }}" wire:navigate class="app-topbar-logo lg:hidden" aria-label="ZeraFase, painel"><x-logo class="h-9 w-auto" /></a>
            <div class="app-topbar-actions">
                <x-accessibility.menu />
                <button type="button" class="hud-bell hud-sound" x-data x-on:click="$store.sfx.toggle()" x-bind:aria-pressed="$store.sfx.on ? 'true' : 'false'" aria-pressed="true">
                    <span x-show="$store.sfx.on"><x-pixel name="speaker" class="w-5" on-light /></span>
                    <span x-show="! $store.sfx.on" x-cloak><x-pixel name="speaker-off" class="w-5" on-light /></span>
                    <span class="sr-only">Sons do ZeraFase</span>
                </button>
                <livewire:hud />
                <button type="button" class="app-menu-toggle btn-quiet text-azul lg:hidden" x-ref="menuToggle" x-on:click="menu = !menu" aria-expanded="false" x-bind:aria-expanded="menu ? 'true' : 'false'" aria-controls="menu-principal">Menu</button>
            </div>
        </header>

        <aside id="menu-principal" class="app-sidebar hidden flex-col bg-azul text-white lg:sticky lg:top-0 lg:overflow-y-auto lg:col-start-1 lg:row-span-2 lg:row-start-1 lg:flex lg:h-dvh" x-bind:class="menu && 'flex!'" x-on:keydown.escape="if (menu) { menu = false; $refs.menuToggle.focus() }">
            <a href="{{ route('dashboard') }}" wire:navigate class="app-sidebar-logo hidden border-b-4 border-noite bg-white px-5 py-4 lg:block" aria-label="ZeraFase, painel"><x-logo class="h-auto w-full" /></a>

            <nav class="grid gap-1 p-3" aria-label="Principal">
                <x-ui.nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')" sprite="home" data-tour="nav-dashboard">Painel</x-ui.nav-link>
                <x-ui.nav-link :href="route('classrooms.index')" :active="request()->routeIs('classrooms.*', 'quizzes.*', 'question-games.*') && ! request()->routeIs('classrooms.browse')" sprite="book" data-tour="nav-classrooms">Turmas</x-ui.nav-link>
                @if (auth()->user()->isStudent())
                    <x-ui.nav-link :href="route('classrooms.browse')" :active="request()->routeIs('classrooms.browse')" sprite="lens" data-tour="nav-browse">Procurar turmas</x-ui.nav-link>
                @endif
                @if (auth()->user()->seesRanking())
                    <x-ui.nav-link :href="route('ranking')" :active="request()->routeIs('ranking')" sprite="trophy" data-tour="nav-ranking">Ranking</x-ui.nav-link>
                @endif
                @if (auth()->user()->isStudent())
                    <x-ui.nav-link :href="route('account.points')" :active="request()->routeIs('account.points')" sprite="coin">Meus SenaCoins</x-ui.nav-link>
                @endif
                @can('administer')
                    <p class="mt-4 px-3 text-xs font-semibold uppercase tracking-[0.14em] text-pessego">Administração</p>
                    <x-ui.nav-link :href="route('admin.users')" :active="request()->routeIs('admin.users')" sprite="users">Usuários</x-ui.nav-link>
                    <x-ui.nav-link :href="route('admin.participation')" :active="request()->routeIs('admin.participation')" sprite="chart">Participação</x-ui.nav-link>
                    <x-ui.nav-link :href="route('admin.audit')" :active="request()->routeIs('admin.audit')" sprite="scroll">Auditoria</x-ui.nav-link>
                @endcan
            </nav>

            <div class="mt-3 flex items-center gap-3 border-t-2 border-white/20 p-4 lg:mt-auto">
                <x-ui.avatar :name="auth()->user()->name" class="avatar-light" />
                <div class="min-w-0 flex-1">
                    <p class="truncate font-semibold">{{ auth()->user()->name }}</p>
                    <p class="text-sm text-white/80">{{ auth()->user()->role->label() }}</p>
                    @if (auth()->user()->isStudent())
                        <livewire:my-activities />
                    @endif
                    <form method="POST" action="{{ route('logout') }}" class="mt-1">
                        @csrf
                        <button type="submit" class="btn-quiet text-sm">Sair</button>
                    </form>
                </div>
                {{-- The other account options wait behind the gear, which opens upward over the menu. --}}
                <div class="account-menu self-start" x-data="{ options: false }" x-on:click.outside="options = false" x-on:keydown.escape="if (options) { $event.stopPropagation(); options = false; $refs.gear.focus() }">
                    <button type="button" class="account-menu-button" x-ref="gear" data-tour="tour-replay" x-on:click="options = ! options" x-bind:aria-expanded="options ? 'true' : 'false'" aria-expanded="false" aria-controls="opcoes-da-conta">
                        <x-pixel name="gear" class="w-8" />
                        <span class="sr-only">Opções da conta</span>
                    </button>
                    <div id="opcoes-da-conta" class="account-menu-panel" x-show="options" x-cloak x-transition.opacity.duration.100ms>
                        @if ($pageTour)
                            <button type="button" class="account-menu-item" x-on:click="options = false; menu = false; $dispatch('tour-start')">Ver o tour</button>
                        @endif
                        <a class="account-menu-item" href="{{ route('password.change') }}" wire:navigate>Trocar senha</a>
                        @if (auth()->user()->isTeacher())
                            <livewire:account.assistant-switch />
                        @endif
                    </div>
                </div>
            </div>
        </aside>

        <main id="conteudo" tabindex="-1" class="w-full min-w-0 px-4 py-6 sm:px-8 sm:py-8 lg:col-start-2 lg:row-start-2 lg:pt-2">
            <div class="mx-auto w-full max-w-[120rem]">{{ $slot }}</div>
        </main>
    </div>

    <x-ui.toasts />
    <livewire:tour :name="$pageTour" />

    @if (session('entrance'))
        <x-stage-curtain mode="opening" :name="session('entrance')" x-data x-init="setTimeout(() => $el.remove(), 2200)" />
    @endif
</body>
</html>
