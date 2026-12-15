{{-- An activity without questions: the student says when it is done and the teacher sees who still has to do it. --}}
@if ($isStudent)
    @php($finishedAt = $doneAt->get($post->id))
    <div @class(['post-done', 'post-done-finished' => $finishedAt])>
        @if ($finishedAt)
            <p class="font-semibold text-azul" role="status"><span aria-hidden="true">✓</span> Feita em <time datetime="{{ $finishedAt->toIso8601String() }}">{{ $finishedAt->format('d/m/Y') }}</time></p>
            @if ($classroom->isActive())
                <button type="button" class="btn-quiet text-sm" wire:click="undoDone({{ $post->id }})" wire:loading.attr="disabled" wire:target="undoDone({{ $post->id }})">Desmarcar<span class="sr-only"> {{ $post->title }}</span></button>
            @endif
        @elseif ($classroom->isActive())
            <x-ui.button wire:click="markDone({{ $post->id }})" wire:loading.attr="disabled" wire:target="markDone({{ $post->id }})">Marcar como feita<span class="sr-only">: {{ $post->title }}</span></x-ui.button>
            <p class="text-sm">Terminou? Marque aqui para o professor saber.</p>
        @else
            <p class="text-sm">A turma foi encerrada e esta atividade ficou sem marcar.</p>
        @endif
    </div>
@elseif ($canManage)
    @php($unfinished = $students->whereNotIn('id', $doneBy->get($post->id, [])))
    <details class="post-seen">
        <summary>Feita por {{ $students->count() - $unfinished->count() }} de {{ $students->count() }}</summary>
        @if ($students->isEmpty())
            <p class="mt-1">A turma ainda não tem alunos.</p>
        @elseif ($unfinished->isEmpty())
            <p class="mt-1">Toda a turma fez.</p>
        @else
            <p class="mt-1"><span class="font-semibold">Ainda não fizeram:</span> {{ $unfinished->pluck('name')->sort()->implode(', ') }}</p>
        @endif
    </details>
@endif
