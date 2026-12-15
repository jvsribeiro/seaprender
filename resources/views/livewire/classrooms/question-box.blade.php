<section class="mt-4 grid grid-cols-1 gap-3 border-2 border-noite/10 bg-creme/50 p-3 sm:p-4" @if ($isOpen && $answeringId === null) wire:poll.10s.visible @endif>
    @error('response')
        <p class="alert" role="alert">{{ $message }}</p>
    @enderror

    @include('livewire.classrooms.participation-head', [
        'what' => 'caixa',
        'question' => 'Encerrar esta caixa de dúvidas?',
        'consequence' => 'Os alunos não mandam mais dúvidas. Você ainda pode responder às que já chegaram.',
    ])

    @if ($isStudent && $isOpen)
        <form wire:submit="ask" class="grid grid-cols-1 gap-2">
            <label for="duvida-{{ $post->id }}" class="text-sm font-semibold">Qual é a sua dúvida?</label>
            <textarea id="duvida-{{ $post->id }}" rows="2" maxlength="{{ \App\Livewire\Classrooms\QuestionBox::MAX_LENGTH }}" class="field-input" wire:model="question" required aria-describedby="duvida-{{ $post->id }}-ajuda" @error('question') aria-invalid="true" @enderror></textarea>
            @error('question')
                <p class="text-sm font-medium text-erro" role="alert">{{ $message }}</p>
            @enderror
            <p id="duvida-{{ $post->id }}-ajuda" class="text-sm text-noite/80">Os colegas leem a pergunta, mas não veem o seu nome. O professor pode ver quem perguntou.</p>
            <x-ui.button type="submit" class="justify-self-start" wire:loading.attr="disabled" wire:target="ask">Enviar dúvida</x-ui.button>
        </form>
    @endif

    <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
        <p class="text-sm font-semibold" aria-live="polite">
            {{ match ($waitingCount) { 0 => 'Nenhuma dúvida esperando resposta.', 1 => '1 dúvida esperando resposta', default => $waitingCount.' dúvidas esperando resposta' } }}@if ($waitingCount > $waiting->count()). Mostrando as {{ $waiting->count() }} mais votadas.@endif
        </p>
        @if ($canManage && $waitingCount + $answeredCount > 0)
            <button type="button" class="btn-quiet text-sm" wire:click="$toggle('showNames')" aria-pressed="{{ $showNames ? 'true' : 'false' }}">
                {{ $showNames ? 'Esconder nomes' : 'Ver quem perguntou' }}
            </button>
        @endif
    </div>

    @if ($waiting->isNotEmpty())
        <ul class="grid gap-2">
            @foreach ($waiting as $item)
                <li class="box-question" wire:key="question-{{ $item->id }}">
                    <div class="min-w-0 flex-1 basis-56">
                        <p class="whitespace-pre-line wrap-anywhere">{{ $item->body }}</p>
                        @if ($canSeeNames)
                            <p class="mt-0.5 text-sm text-noite/80">Perguntado por {{ $item->user->name }}</p>
                        @elseif ($isStudent && $item->user_id === $userId)
                            <p class="mt-0.5 text-sm font-semibold text-azul">Sua dúvida</p>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        @if ($isStudent && $isOpen && $item->user_id !== $userId)
                            <button type="button" class="chip" aria-pressed="{{ $item->is_voted ? 'true' : 'false' }}" data-sfx="pop" wire:click="toggleVote({{ $item->id }})" wire:loading.attr="disabled" wire:target="toggleVote({{ $item->id }})">
                                Também tenho essa dúvida<span class="sr-only">: {{ $item->body }}</span>@if ($item->voters_count > 0) · {{ $item->voters_count }}@endif
                            </button>
                        @elseif ($item->voters_count > 0)
                            <span class="text-sm font-semibold">+{{ $item->voters_count }} com a mesma dúvida</span>
                        @endif

                        @if ($canManage && $answeringId !== $item->id && $post->classroom->isActive())
                            <button type="button" class="btn-px btn-sm" wire:click="startAnswer({{ $item->id }})">Responder<span class="sr-only">: {{ $item->body }}</span></button>
                        @endif

                        @if ($canManage || ($isStudent && $item->user_id === $userId))
                            <x-ui.confirm title="Apagar esta dúvida?" label="Apagar" action="remove({{ $item->id }})">
                                <x-slot:trigger>
                                    <button type="button" class="btn-quiet text-sm text-erro">Apagar<span class="sr-only"> a dúvida: {{ $item->body }}</span></button>
                                </x-slot:trigger>
                                A dúvida some da caixa para toda a turma.
                            </x-ui.confirm>
                        @endif
                    </div>

                    @if ($canManage && $answeringId === $item->id)
                        <form wire:submit="saveAnswer" class="grid w-full grid-cols-1 gap-2 border-t-2 border-noite/10 pt-3">
                            <label for="resposta-{{ $item->id }}" class="text-sm font-semibold">Resposta (opcional)</label>
                            <textarea id="resposta-{{ $item->id }}" rows="3" maxlength="1000" class="field-input" wire:model="answer" placeholder="Deixe em branco se você já respondeu em voz alta." x-data x-init="$nextTick(() => $el.focus())" @error('answer') aria-invalid="true" aria-describedby="resposta-{{ $item->id }}-erro" @enderror></textarea>
                            @error('answer')
                                <p id="resposta-{{ $item->id }}-erro" class="text-sm font-medium text-erro" role="alert">{{ $message }}</p>
                            @enderror
                            <div class="flex flex-wrap items-center gap-3">
                                <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="saveAnswer">Marcar como respondida</x-ui.button>
                                <button type="button" class="btn-quiet text-sm" wire:click="cancelAnswer">Cancelar</button>
                            </div>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    @if ($answeredCount > 0)
        <div class="grid gap-2">
            <button type="button" class="btn-quiet justify-self-start text-sm" wire:click="$toggle('showAnswered')" aria-expanded="{{ $showAnswered ? 'true' : 'false' }}">
                @if ($showAnswered)
                    Esconder respondidas
                @else
                    Ver {{ $answeredCount === 1 ? '1 dúvida respondida' : $answeredCount.' dúvidas respondidas' }}
                @endif
            </button>
            @if ($answered)
                <ul class="grid gap-2">
                    @foreach ($answered as $item)
                        <li class="box-question box-question-answered" wire:key="question-{{ $item->id }}">
                            <div class="min-w-0 flex-1 basis-56">
                                <p class="whitespace-pre-line wrap-anywhere">{{ $item->body }}</p>
                                <p class="mt-1 whitespace-pre-line wrap-anywhere"><span class="font-semibold text-azul">{{ $item->answer === null ? 'Respondida em aula.' : 'Resposta:' }}</span> {{ $item->answer }}</p>
                                @if ($canSeeNames)
                                    <p class="mt-0.5 text-sm text-noite/80">Perguntado por {{ $item->user->name }}</p>
                                @endif
                            </div>
                            @if ($canManage && $post->classroom->isActive())
                                <button type="button" class="btn-quiet text-sm" wire:click="reopen({{ $item->id }})">Reabrir<span class="sr-only"> a dúvida: {{ $item->body }}</span></button>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif
</section>
