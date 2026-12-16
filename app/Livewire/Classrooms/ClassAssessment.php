<?php

namespace App\Livewire\Classrooms;

use App\Actions\Aptitudes\AssessClassroom;
use App\Enums\AptitudeLevel;
use App\Models\Aptitude;
use App\Models\Classroom;
use App\Models\User;
use App\Support\AptitudeTrail;
use App\Support\ClassroomProgress;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * One moment of the class, such as a project or a practical lesson, assessed for every student in a single table.
 */
#[Title('Avaliar a turma')]
class ClassAssessment extends Component
{
    #[Locked]
    public Classroom $classroom;

    public string $title = '';

    public string $assessedOn = '';

    /** @var list<string> Ids of the aptitudes that could be seen in this moment. Each one is a column of the table. */
    public array $chosen = [];

    /** @var array<int, array<int, string>> Level marked, keyed by student id and then by aptitude id. */
    public array $levels = [];

    /** @var array<int, string> Comment for each student, keyed by student id. */
    public array $comments = [];

    public function mount(Classroom $classroom): void
    {
        Gate::authorize('manageTrail', $classroom);

        $this->classroom = $classroom;
        $this->assessedOn = today()->toDateString();
    }

    /**
     * Give the same level to every student still blank in an aptitude. The teacher then corrects the exceptions.
     */
    public function fillColumn(int $aptitudeId, int $level): void
    {
        if (AptitudeLevel::tryFrom($level) === null) {
            return;
        }

        foreach ($this->openTrails() as $studentId) {
            if (blank($this->levels[$studentId][$aptitudeId] ?? null)) {
                $this->levels[$studentId][$aptitudeId] = (string) $level;
            }
        }
    }

    public function save(AssessClassroom $assessClassroom): void
    {
        Gate::authorize('manageTrail', $this->classroom);

        $this->validate([
            'title' => ['required', 'string', 'max:160'],
            'assessedOn' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'chosen' => ['required', 'array'],
            'chosen.*' => ['integer'],
            'levels' => ['array'],
            'levels.*' => ['array'],
            'levels.*.*' => ['nullable', Rule::enum(AptitudeLevel::class)],
            'comments' => ['array'],
            'comments.*' => ['nullable', 'string', 'max:2000'],
        ], [
            'assessedOn.date_format' => 'Informe uma data válida.',
            'assessedOn.before_or_equal' => 'A data não pode estar no futuro.',
            'chosen.required' => 'Escolha pelo menos uma aptidão.',
        ], [
            'title' => 'o que foi avaliado',
            'assessedOn' => 'data',
            'levels.*.*' => 'nível',
            'comments.*' => 'comentário',
        ]);

        $this->dropWhatLeftTheClass();

        $students = [];

        foreach ($this->openTrails() as $studentId) {
            $levels = $this->levelsOf($studentId);
            $comment = $this->comments[$studentId] ?? null;

            if ($levels !== []) {
                $students[$studentId] = ['levels' => array_map(intval(...), $levels), 'comment' => $comment];
            } elseif (filled($comment)) {
                throw ValidationException::withMessages(["comments.{$studentId}" => 'Marque um nível para este aluno. Só o comentário não é salvo.']);
            }
        }

        /** @var User $teacher */
        $teacher = Auth::user();

        $assessClassroom->handle($teacher, $this->classroom, ['title' => $this->title, 'assessed_on' => $this->assessedOn], $students);

        session()->put('toast', count($students) === 1 ? '1 aluno avaliado.' : count($students).' alunos avaliados.');

        // The back button of the browser brings this page as it was left: blank, so nobody is assessed twice.
        $this->reset('title', 'chosen', 'levels', 'comments');
        $this->redirectRoute('classrooms.show', [$this->classroom, 'aba' => 'trilha'], navigate: true);
    }

    public function render(): View
    {
        Gate::authorize('manageTrail', $this->classroom);

        $aptitudes = $this->classroom->aptitudes()->inUse()->get();
        $open = $this->openTrails();

        return view('livewire.classrooms.class-assessment', [
            'isWriting' => $this->title !== '' || $this->chosen !== [],
            'aptitudes' => $aptitudes,
            'columns' => $aptitudes->filter(fn (Aptitude $aptitude): bool => in_array((string) $aptitude->id, $this->chosen, true)),
            'students' => ClassroomProgress::students($this->classroom)->whereKey($open)->orderBy('name')->orderBy('id')->get(['id', 'name']),
            'latest' => AptitudeTrail::latestLevels($this->classroom, $open),
            'delivered' => $this->classroom->finalReviews()->whereIn('user_id', ClassroomProgress::students($this->classroom)->select('users.id'))->count(),
        ]);
    }

    /**
     * The levels marked for a student in the columns on the screen. One marked before the teacher closed its column is
     * left out.
     *
     * @return array<int, string>
     */
    private function levelsOf(int $studentId): array
    {
        return array_filter(array_intersect_key($this->levels[$studentId] ?? [], array_flip($this->chosen)), filled(...));
    }

    /**
     * An aptitude or a student may leave the table while the teacher fills it in: the list changes in another tab, the
     * final review is delivered. The teacher hears about it and checks the table before anybody is assessed.
     *
     * @throws ValidationException
     */
    private function dropWhatLeftTheClass(): void
    {
        $inUse = array_values(array_intersect($this->chosen, $this->classroom->aptitudes()->inUse()->pluck('id')->all()));

        if (count($inUse) < count($this->chosen)) {
            $this->chosen = $inUse;

            throw ValidationException::withMessages(['chosen' => 'Uma das aptidões marcadas saiu da lista da turma. Confira a tabela e salve de novo.']);
        }

        $gone = array_filter(
            array_diff(array_filter(array_keys($this->levels + $this->comments), is_int(...)), $this->openTrails()),
            fn (int $studentId): bool => $this->levelsOf($studentId) !== [] || filled($this->comments[$studentId] ?? null),
        );
        $names = $this->classroom->enrollments()->whereIn('user_id', $gone)->with('user:id,name')->get()->pluck('user.name');

        if ($names->isNotEmpty()) {
            $this->levels = array_diff_key($this->levels, array_flip($gone));
            $this->comments = array_diff_key($this->comments, array_flip($gone));

            throw ValidationException::withMessages(['levels' => "Fora desta avaliação, porque o relatório final já foi entregue ou a matrícula acabou: {$names->join(', ', ' e ')}. Confira a tabela e salve de novo."]);
        }
    }

    /**
     * Students who can still be assessed: those without a final review.
     *
     * @return list<int>
     */
    private function openTrails(): array
    {
        return ClassroomProgress::students($this->classroom)
            ->whereNotIn('users.id', $this->classroom->finalReviews()->select('user_id'))
            ->pluck('id')->all();
    }
}
