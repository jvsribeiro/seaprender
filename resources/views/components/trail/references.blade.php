@use('App\Support\AptitudeCatalog')

<div {{ $attributes->class('text-sm') }}>
    <p class="text-noite/80">A trilha é do ZeraFase. Estas são as fontes que orientaram cada parte dela; citar uma fonte não quer dizer que ela aprovou o projeto.</p>
    <ol class="mt-3 grid gap-3">
        @foreach (AptitudeCatalog::REFERENCES as $reference)
            <li class="border-l-4 border-laranja pl-3">
                <p>{{ $reference['use'] }}</p>
                <p class="mt-1"><a class="text-azul underline underline-offset-2" href="{{ $reference['url'] }}" target="_blank" rel="noopener noreferrer">{{ $reference['citation'] }}<span class="sr-only"> (abre em outra aba)</span></a></p>
            </li>
        @endforeach
    </ol>
</div>
