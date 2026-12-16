@props(['code', 'title', 'text'])

@php
    // Something was done on the way here, such as confirming the e-mail, and the person still has to hear it worked.
    $notice = session()->pull('toast');
    session()->forget('toast-link');
@endphp

<x-layout :title="$title.' | ZeraFase'">
    <div class="relative flex flex-1 flex-col">
        <header class="relative z-20 mx-auto flex w-full max-w-2xl items-center justify-between gap-4 px-4 pt-12 sm:px-6">
            <span class="plaque"><x-logo class="h-10 w-auto" /></span>
            <x-accessibility.menu />
        </header>
        <main id="conteudo" tabindex="-1" class="relative z-10 mx-auto flex w-full max-w-2xl flex-1 flex-col justify-center px-4 pb-32 sm:px-6">
            @if ($notice)
                <p class="toast mt-8 self-start" role="status">{{ $notice }}</p>
            @endif
            <p class="mt-10 font-marca text-7xl font-bold tabular-nums text-laranja sm:text-8xl">{{ $code }}</p>
            <h1 class="mt-3 font-marca text-3xl font-semibold">{{ $title }}</h1>
            <p class="mt-2 text-lg text-white/90">{{ $text }}</p>
            <div class="mt-7 flex flex-wrap gap-4">
                {{ $slot }}
                <a @class(['btn-px', 'btn-secondary' => $slot->isNotEmpty()]) href="{{ url('/') }}">Voltar ao início</a>
            </div>
        </main>
        <x-scene />
    </div>
</x-layout>
