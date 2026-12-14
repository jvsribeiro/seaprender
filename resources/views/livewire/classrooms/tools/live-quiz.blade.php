<div class="card">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0 flex-1">
            @include('livewire.classrooms.tools.header', [
                'description' => 'Abra uma sala a partir de um quiz da turma. Os alunos entram pelo mural e jogam pergunta por pergunta.',
            ])
        </div>
        <x-ui.button variant="secondary" :href="route('quizzes.create', $classroom)">Criar novo quiz</x-ui.button>
    </div>

    @if ($activeRoom)
        <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-2 border-noite/10 bg-creme p-3">
            <p class="wrap-anywhere font-semibold">{{ $activeRoom->title }} · Sala aberta</p>
            <x-ui.button :href="route('quizzes.live', $activeRoom)">Voltar à sala</x-ui.button>
        </div>
    @elseif ($quizzes->isNotEmpty())
        <form wire:submit="openQuiz" class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-[minmax(0,1fr)_10rem_auto] sm:items-start">
            <div>
                <label for="live-quiz-choice" class="mb-1 block text-sm font-semibold">Quiz da turma</label>
                <select id="live-quiz-choice" class="field-input" wire:model="quizId" required @error('quizId') aria-invalid="true" aria-describedby="live-quiz-choice-error" @enderror>
                    <option value="">Selecione um quiz</option>
                    @foreach ($quizzes as $quiz)
                        <option value="{{ $quiz->id }}" wire:key="quiz-option-{{ $quiz->id }}">{{ $quiz->title }}</option>
                    @endforeach
                </select>
                @error('quizId') <p id="live-quiz-choice-error" class="mt-1 text-sm font-medium text-erro">{{ $message }}</p> @enderror
            </div>
            <x-ui.input name="seconds" label="Segundos por pergunta" type="number" inputmode="numeric" min="10" max="120" required />
            <x-ui.button type="submit" class="sm:mt-6" wire:loading.attr="disabled" wire:target="openQuiz">Abrir sala</x-ui.button>
        </form>
    @else
        <p class="mt-4 text-sm font-semibold">Crie um quiz com perguntas para abrir a primeira sala.</p>
    @endif

    @if ($finishedRooms->isNotEmpty())
        <h4 class="mt-5 border-t-2 border-noite/10 pt-4 font-marca text-lg font-semibold text-azul">Últimas partidas</h4>
        @include('livewire.classrooms.tools.finished-rooms')
    @endif
</div>
