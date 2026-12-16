{{--
    Short notices that go away by themselves and, after a teacher publishes, the link of the activity to paste in Teams.
    Whoever redirects leaves them in the session with put(), and this page takes them out. Flashed, they would get lost
    when the bell asks for news before the next page opens.
--}}
@php($first = ['message' => session()->pull('toast'), 'link' => session()->pull('toast-link')])
<div
    class="fixed inset-x-4 bottom-4 z-50 grid justify-items-end gap-2 print:hidden sm:left-auto sm:right-6"
    x-data="toasts(@js($first['message'] ? $first : null))"
    x-on:toast.window="add($event.detail)"
>
    <template x-if="share">
        <section class="card share-card" aria-labelledby="share-title" x-on:keydown.escape="closeShare()">
            <div class="flex flex-wrap items-center justify-between gap-x-3">
                <h2 id="share-title" class="min-w-0 flex-1 basis-48 font-marca text-lg font-semibold leading-snug text-azul" x-text="share.message"></h2>
                <button type="button" class="btn-quiet shrink-0 text-sm" x-on:click="closeShare()">Fechar<span class="sr-only"> o link da atividade</span></button>
            </div>
            <p id="share-help" class="mt-1 text-sm">Cole o link no Teams. Ele só abre para quem entrou na conta e está na turma.</p>
            <label for="share-address" class="sr-only">Link da atividade</label>
            <input id="share-address" type="text" readonly class="field-input mt-3 text-sm" x-ref="address" x-bind:value="share.link" x-on:focus="$el.select()">
            <button type="button" class="btn-px btn-sm mt-3" aria-describedby="share-help" x-ref="copy" x-show="! share.byHand" x-on:click="copyShared()">Copiar link</button>
        </section>
    </template>

    <div class="grid justify-items-end gap-2" role="status" aria-live="polite">
        <template x-for="notice in notices" x-bind:key="notice.id">
            <p class="toast" x-text="notice.message"></p>
        </template>
    </div>
</div>
