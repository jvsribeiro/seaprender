@php
    $switches = [
        'contrast' => ['Alto contraste', 'Fundo preto, texto branco e botões amarelos.'],
        'font' => ['Letra mais simples', 'Troca as letras desenhadas por uma sem enfeites.'],
        'spacing' => ['Mais espaço no texto', 'Afasta letras, palavras e linhas.'],
        'links' => ['Destacar links', 'Sublinha e pinta de amarelo.'],
        'still' => ['Parar animações', 'Moedas, nuvens e transições ficam paradas.'],
    ];
@endphp

{{-- Works on every page, with or without Alpine: resources/js/accessibility.js does the rest. --}}
<div class="a11y-menu" data-a11y-menu>
    <button type="button" class="hud-bell" data-a11y-toggle aria-expanded="false" aria-controls="painel-acessibilidade">
        <x-accessibility.symbol class="size-6 shrink-0" />
        <span class="a11y-menu-label">Acessibilidade</span>
    </button>

    <section id="painel-acessibilidade" class="a11y-panel" aria-labelledby="titulo-acessibilidade" hidden>
        <div class="flex items-center justify-between gap-3">
            <h2 id="titulo-acessibilidade" class="hud-panel-title">Acessibilidade</h2>
            <button type="button" class="btn-quiet text-sm" data-a11y-close>Fechar<span class="sr-only"> acessibilidade</span></button>
        </div>

        <div class="a11y-row" role="group" aria-labelledby="a11y-texto">
            <p id="a11y-texto" class="font-semibold">Tamanho do texto</p>
            <div class="flex items-center gap-2">
                <button type="button" class="a11y-step" data-a11y-text="-1"><span aria-hidden="true">A−</span><span class="sr-only">Diminuir o texto</span></button>
                <span class="a11y-size" data-a11y-size role="status">100%</span>
                <button type="button" class="a11y-step" data-a11y-text="1"><span aria-hidden="true">A+</span><span class="sr-only">Aumentar o texto</span></button>
            </div>
        </div>

        @foreach ($switches as $name => [$label, $hint])
            <button type="button" class="a11y-row a11y-switch" role="switch" aria-checked="false" aria-labelledby="a11y-{{ $name }}" aria-describedby="a11y-{{ $name }}-dica" data-a11y-switch="{{ $name }}">
                <span class="min-w-0">
                    <span id="a11y-{{ $name }}" class="block font-semibold">{{ $label }}</span>
                    <span id="a11y-{{ $name }}-dica" class="block text-sm">{{ $hint }}</span>
                </span>
                <span class="switch-track" aria-hidden="true"></span>
            </button>
        @endforeach

        <div class="a11y-actions">
            <div class="a11y-speech">
                <button type="button" class="btn-px btn-sm btn-secondary w-full" data-a11y-read="conteudo" data-a11y-read-label="Ouvir a página">Ouvir a página</button>
                <p class="mt-2 text-sm">Para ouvir só uma parte, selecione o trecho antes de clicar.</p>
            </div>
            <div>
                <button type="button" class="btn-px btn-sm btn-secondary w-full" data-a11y-libras>Traduzir para Libras</button>
                <p class="mt-2 text-sm">Abre o VLibras, do governo federal. Depois, clique no texto que quer ver em Libras.</p>
            </div>
        </div>

        <p class="text-sm font-semibold" role="status" data-a11y-message></p>

        <div class="a11y-foot">
            <button type="button" class="btn-quiet text-sm" data-a11y-reset>Voltar ao padrão</button>
            <p class="text-sm">As escolhas ficam só neste navegador. No computador da escola, volte ao padrão ao sair.</p>
        </div>
    </section>
</div>
