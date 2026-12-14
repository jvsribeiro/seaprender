<section class="comments" aria-label="Comentários de {{ $post->title }}">
    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
        <button type="button" class="comments-toggle" wire:click="$toggle('open')" aria-expanded="{{ $open ? 'true' : 'false' }}">
            <span aria-hidden="true">💬</span>
            @if ($total === 0)
                {{ $canComment ? 'Comentar' : 'Comentários' }}
            @else
                {{ $total === 1 ? '1 comentário' : $total.' comentários' }}
            @endif
        </button>
        @if ($post->comments_locked)
            <span class="text-sm text-noite/70">Fechados pelo professor</span>
        @endif
        @if ($open && $canManage)
            <button type="button" class="btn-quiet ml-auto text-sm" wire:click="toggleLock" wire:loading.attr="disabled">
                {{ $post->comments_locked ? 'Reabrir comentários' : 'Fechar comentários' }}
            </button>
        @endif
    </div>

    @if ($open)
        @if ($hidden > 0 && ! $expanded)
            <button type="button" class="btn-quiet mt-1 text-sm font-semibold" wire:click="$set('expanded', true)">
                Ver {{ $hidden === 1 ? 'mais 1 comentário' : 'mais '.$hidden.' comentários' }}
            </button>
        @elseif ($hidden > 0)
            <p class="mt-1 text-sm text-noite/70">Mostrando os comentários mais recentes.</p>
        @endif

        @if ($comments->isNotEmpty())
            <ul class="mt-2 grid gap-2">
                @foreach ($comments as $comment)
                    <li class="comment" wire:key="comment-{{ $comment->id }}">
                        <x-ui.avatar :name="$comment->user?->name ?? '?'" class="comment-avatar" />
                        <div class="min-w-0 flex-1">
                            <p class="text-sm">
                                <span class="font-bold">{{ $comment->user?->name ?? 'Conta removida' }}</span>
                                @if ($comment->user_id === $teacherId) <span class="font-semibold text-azul">· Professor</span> @endif
                                <span class="text-noite/65">· {{ $comment->created_at->diffForHumans() }}</span>
                            </p>
                            <p class="mt-0.5 whitespace-pre-line wrap-anywhere">{{ $comment->body }}</p>
                        </div>
                        @if ($canManage || $comment->user_id === $userId)
                            <x-ui.confirm title="Apagar este comentário?" label="Apagar" action="remove({{ $comment->id }})">
                                <x-slot:trigger>
                                    <button type="button" class="btn-quiet text-sm text-erro">Apagar<span class="sr-only"> comentário de {{ $comment->user?->name }}</span></button>
                                </x-slot:trigger>
                                O comentário some do mural para toda a turma.
                            </x-ui.confirm>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($canComment)
            <form wire:submit="comment" class="mt-2 flex flex-wrap items-start gap-2">
                <div class="min-w-0 flex-1 basis-56">
                    <label for="comentario-{{ $post->id }}" class="sr-only">Escreva um comentário em {{ $post->title }}</label>
                    <textarea
                        id="comentario-{{ $post->id }}"
                        rows="1"
                        maxlength="1000"
                        class="field-input comment-input"
                        placeholder="{{ $canManage ? 'Responda à turma…' : 'Comente ou tire uma dúvida…' }}"
                        wire:model="body"
                        x-data
                        x-on:input="$el.style.height = 'auto'; $el.style.height = Math.min($el.scrollHeight, 160) + 'px'"
                        x-on:keydown.enter.prevent="if (! $event.shiftKey) { $el.form.requestSubmit() } else { $el.setRangeText('\n', $el.selectionStart, $el.selectionEnd, 'end'); $el.dispatchEvent(new Event('input')) }"
                        @error('body') aria-invalid="true" aria-describedby="comentario-{{ $post->id }}-erro" @enderror
                    ></textarea>
                    @error('body') <p id="comentario-{{ $post->id }}-erro" class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p> @enderror
                </div>
                <x-ui.button type="submit" variant="secondary" wire:loading.attr="disabled" wire:target="comment">Comentar</x-ui.button>
            </form>
        @elseif ($post->comments_locked)
            <p class="mt-2 text-sm text-noite/70">O professor fechou os comentários desta publicação.</p>
        @endif
    @endif
</section>
