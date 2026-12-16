@use('App\Support\ActivityLink')
@use('App\Support\EmailConfirmation')

<x-layout :title="$tab === 'login' ? 'Entrar | ZeraFase' : 'ZeraFase | Toda aula é uma fase nova'">
    <x-auth-scene>
        <h2 id="titulo-acesso" class="sr-only">{{ $tab === 'login' ? 'Entrar' : 'Criar conta' }}</h2>

        <nav class="flex gap-1" aria-label="Acesso">
            <a class="auth-tab" href="{{ route('home') }}" @if ($tab === 'register') aria-current="page" @endif>Criar conta</a>
            <a class="auth-tab" href="{{ route('login') }}" @if ($tab === 'login') aria-current="page" @endif>Entrar</a>
        </nav>

        @if (session('status'))
            <p class="mt-4 bg-creme p-3 text-sm font-medium" role="status">{{ session('status') }}</p>
        @elseif (ActivityLink::waitsForLogin())
            <p class="mt-4 bg-creme p-3 text-sm font-medium" role="status">{{ $tab === 'login' ? 'Entre na sua conta para abrir a atividade.' : 'Crie a sua conta e entre na turma para abrir a atividade.' }}</p>
        @endif

        @if ($tab === 'login')
            <form method="POST" action="{{ route('login.store') }}" class="mt-6 grid gap-4" data-stage-transition>
                @csrf
                <x-field name="email" label="E-mail" type="email" autocomplete="username" />
                <x-field name="password" label="Senha" type="password" autocomplete="current-password" />
                <div class="flex flex-wrap items-center justify-between gap-2 text-sm font-medium">
                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="remember" class="size-4 accent-azul">
                        Manter conectado
                    </label>
                    <a class="text-azul underline underline-offset-2" href="{{ route('password.request') }}">Esqueci a senha</a>
                </div>
                <button type="submit" class="btn-px mt-1 w-full" data-label="Entrar" data-loading-label="Entrando…">Entrar</button>
            </form>
        @else
            @php($confirmsEmail = EmailConfirmation::required())
            <ol class="auth-steps mt-5" aria-label="Como funciona">
                <li style="--delay: 0.5s"><span>1</span> Crie a conta</li>
                @if ($confirmsEmail)
                    <li style="--delay: 0.6s"><span>2</span> Confirme o e-mail</li>
                @endif
                <li style="--delay: 0.7s"><span>{{ $confirmsEmail ? 3 : 2 }}</span> Peça para entrar na turma</li>
            </ol>
            {{-- Without the confirmation the new account goes straight in, so it gets the login curtain. --}}
            <form method="POST" action="{{ route('register.store') }}" class="mt-5 grid gap-4" @unless ($confirmsEmail) data-stage-transition @endunless>
                @csrf
                <x-field name="name" label="Nome" autocomplete="name" />
                <x-field name="email" label="E-mail" type="email" autocomplete="email" />
                <x-field name="password" label="Senha" type="password" autocomplete="new-password" hint="Pelo menos 8 caracteres." />
                <x-field name="password_confirmation" label="Confirme a senha" type="password" autocomplete="new-password" />
                <button type="submit" class="btn-px mt-1 w-full" data-label="Criar conta" data-loading-label="Criando a conta…">Criar conta</button>
            </form>
        @endif
    </x-auth-scene>
</x-layout>
