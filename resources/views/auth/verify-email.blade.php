<x-layout title="Confirme seu e-mail | ZeraFase">
    <x-auth-scene>
        <h2 id="titulo-acesso" class="font-marca text-2xl font-semibold text-azul">Confirme seu e-mail</h2>
        <p class="mt-1 text-sm">
            Enviamos um link para <strong class="break-all">{{ auth()->user()->email }}</strong>.
            Abra o e-mail e clique em "Confirmar e-mail" para liberar a sua conta.
        </p>

        @if (session('status') === \Laravel\Fortify\Fortify::VERIFICATION_LINK_SENT)
            <p class="mt-4 bg-creme p-3 text-sm font-medium" role="status">Enviamos um novo link. Confira também a caixa de spam.</p>
        @endif

        <form method="POST" action="{{ route('verification.send') }}" class="mt-5 grid gap-4">
            @csrf
            <button type="submit" class="btn-px mt-1 w-full">Reenviar e-mail</button>
        </form>

        <form method="POST" action="{{ route('logout') }}" class="mt-4">
            @csrf
            <button type="submit" class="text-sm font-medium text-azul underline underline-offset-2">Sair e entrar com outra conta</button>
        </form>
    </x-auth-scene>
</x-layout>
