<div class="relative flex flex-1 flex-col">
    <div class="auth-sky" aria-hidden="true">
        @foreach ([[6, 12, 0], [19, 5, -1.1], [28, 24, -2], [44, 8, -0.4], [55, 31, -1.7], [63, 3, -0.9], [72, 19, -2.3], [84, 10, -1.4], [94, 27, -0.2], [13, 36, -2.6], [38, 40, -0.7], [78, 37, -1.9]] as [$left, $top, $delay])
            <span @class(['auth-star', 'is-big' => $loop->index % 4 === 0]) style="left: {{ $left }}%; top: {{ $top }}%; animation-delay: {{ $delay }}s"></span>
        @endforeach
        <span class="auth-cloud top-24 w-28 opacity-80" style="--x: 4%; --speed: 85s; --delay: -12s"><x-pixel name="cloud" class="w-full" /></span>
        <span class="auth-cloud top-10 w-20 opacity-60" style="--x: 38%; --speed: 60s; --delay: -38s"><x-pixel name="cloud" class="w-full" /></span>
        <span class="auth-cloud top-[42%] hidden w-16 opacity-40 sm:block" style="--x: 70%; --speed: 120s; --delay: -75s"><x-pixel name="cloud" class="w-full" /></span>
    </div>

    <header class="relative z-10 w-full px-4 py-5 sm:px-6 lg:px-12">
        <a href="{{ route('home') }}" class="plaque" aria-label="ZeraFase, início"><x-logo class="h-10 w-auto sm:h-12" /></a>
    </header>

    <main class="relative z-10 grid w-full flex-1 grid-cols-1 items-center gap-7 px-4 pb-32 pt-2 sm:px-6 lg:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)] lg:gap-16 lg:px-12 lg:pb-28">
        <div>
            <h1 class="auth-rise font-pixel text-[2.6rem] font-bold leading-[0.98] sm:text-7xl lg:text-[5.2rem]">
                Toda aula é uma <span class="auth-flash text-laranja">fase nova.</span><span class="auth-caret" aria-hidden="true"></span>
            </h1>
            <p class="auth-rise mt-4 max-w-md text-lg leading-snug text-white/90 sm:text-xl sm:leading-relaxed" style="--delay: 0.3s">
                Atividades, entregas e quizzes ao vivo para a sua turma, com XP, SenaCoins e conquistas.
            </p>
            <ul class="auth-perks hidden sm:flex" aria-label="O que tem no ZeraFase">
                <li class="auth-perk" style="--delay: 0.45s"><x-pixel name="star" class="w-5" /> XP e conquistas</li>
                <li class="auth-perk" style="--delay: 0.55s"><x-pixel name="coin" class="w-5" /> SenaCoins e lojinha</li>
                <li class="auth-perk" style="--delay: 0.65s"><x-pixel name="trophy" class="w-5" /> Ranking da turma</li>
                <li class="auth-perk" style="--delay: 0.75s"><x-pixel name="bolt" class="w-5" /> Quiz ao vivo</li>
            </ul>
        </div>

        <section class="auth-card px-frame bg-white p-5 text-noite sm:p-7" aria-labelledby="titulo-acesso">
            <x-pixel name="coin" class="auth-card-coin" />
            {{ $slot }}
        </section>
    </main>

    <x-scene />

    <p class="auth-credits">© {{ now()->year }} ZeraFase · Todos os direitos reservados · Desenvolvido por João Ribeiro</p>

    <x-stage-curtain />

    <script>
        (() => {
            const curtain = document.querySelector('[data-stage-curtain]');
            const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            // The button says what is happening, and the login closes the curtain before it leaves the page.
            document.addEventListener('submit', (event) => {
                const form = event.target;

                if ('sending' in form.dataset) {
                    event.preventDefault();

                    return;
                }

                form.dataset.sending = '';
                const button = form.querySelector('[data-loading-label]');
                if (button) {
                    button.dataset.loading = '';
                    button.textContent = button.dataset.loadingLabel;
                }

                if (curtain && ! still && 'stageTransition' in form.dataset) {
                    event.preventDefault();
                    curtain.classList.add('is-closing');
                    setTimeout(() => form.submit(), 520);
                }
            });

            // Coming back with the browser button may bring this page back as it was left: open it again.
            window.addEventListener('pageshow', (event) => {
                if (! event.persisted) {
                    return;
                }

                curtain?.classList.remove('is-closing');
                document.querySelectorAll('form[data-sending]').forEach((form) => delete form.dataset.sending);
                document.querySelectorAll('[data-loading-label][data-loading]').forEach((button) => {
                    delete button.dataset.loading;
                    button.textContent = button.dataset.label;
                });
            });
        })();
    </script>
</div>
