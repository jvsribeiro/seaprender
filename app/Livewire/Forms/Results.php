<?php

namespace App\Livewire\Forms;

use App\Actions\Classrooms\ActivityPoints;
use App\Enums\FormQuestionType;
use App\Enums\PointRule;
use App\Enums\PointTiming;
use App\Models\Form;
use App\Models\FormResponse;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;

#[Title('Respostas do formulário')]
class Results extends Component
{
    use WithoutUrlPagination, WithPagination;

    private const FILTERS = ['todos', 'responderam', 'faltam', 'colagem'];

    private const SAMPLE_TEXTS = 3;

    #[Locked]
    public Form $form;

    public string $tab = 'resumo';

    public string $filter = 'todos';

    /** Position of the text or file question whose answers are being read, if any. */
    public ?int $question = null;

    /** Student whose answers are being read, if any. */
    public ?int $student = null;

    public string $points = '';

    public string $pointsTiming = 'instant';

    /** Points the teacher gives to the student being read. */
    public string $studentPoints = '';

    public function mount(Form $form): void
    {
        Gate::authorize('manage', $form->classroom);

        $this->form = $form;
        $this->points = (string) $form->pointValue();
        $this->pointsTiming = $form->points_timing->value;
        $this->studentPoints = (string) $form->pointValue();
    }

    public function show(string $tab): void
    {
        Gate::authorize('manage', $this->form->classroom);

        $this->tab = $tab === 'alunos' ? 'alunos' : 'resumo';
        $this->question = null;
        $this->student = null;
    }

    public function filterBy(string $filter): void
    {
        Gate::authorize('manage', $this->form->classroom);

        $this->filter = in_array($filter, self::FILTERS, true) ? $filter : 'todos';
        $this->resetPage('alunos');
    }

    public function openQuestion(int $index): void
    {
        Gate::authorize('manage', $this->form->classroom);

        abort_unless($this->isReadOneByOne($index), 404);

        $this->tab = 'resumo';
        $this->question = $index;
        $this->student = null;
        $this->resetPage('textos');
    }

    public function openStudent(int $studentId): void
    {
        Gate::authorize('manage', $this->form->classroom);

        $this->tab = 'alunos';
        $this->student = $this->students()->findOrFail($studentId)->id;
        $this->question = null;
    }

    public function back(): void
    {
        Gate::authorize('manage', $this->form->classroom);

        $this->question = null;
        $this->student = null;
    }

    public function savePoints(ActivityPoints $activityPoints): void
    {
        $data = $this->validate([
            'points' => ['required', 'integer', 'between:0,'.PointRule::MAX_POINTS],
            'pointsTiming' => ['required', Rule::enum(PointTiming::class)],
        ], [], ['points' => 'SenaCoins', 'pointsTiming' => 'quando dar os SenaCoins']);

        $activityPoints->configure($this->user(), $this->form, (int) $data['points'], PointTiming::from($data['pointsTiming']));

        $this->form->refresh();
        $this->studentPoints = (string) $this->form->pointValue();
        $this->dispatch('toast', message: 'SenaCoins do formulário salvos.');
    }

    /**
     * Give the form value to everyone who answered and has not received points for it yet.
     */
    public function releaseAll(ActivityPoints $activityPoints): void
    {
        $paid = $activityPoints->releaseForm($this->user(), $this->form, $this->responses()->pluck('user_id')->all(), $this->form->pointValue());

        $this->dispatch('sfx', sound: 'coin');
        $this->dispatch('toast', message: match ($paid) {
            0 => 'Todos que responderam já tinham recebido os SenaCoins.',
            1 => 'SenaCoins entregues a 1 aluno.',
            default => "SenaCoins entregues a {$paid} alunos.",
        });
    }

    /**
     * Give the student being read the amount the teacher chose after reading the answers.
     */
    public function giveStudentPoints(ActivityPoints $activityPoints): void
    {
        abort_if($this->student === null, 404);

        $data = $this->validate(['studentPoints' => ['required', 'integer', 'between:1,'.PointRule::MAX_POINTS]], [], ['studentPoints' => 'SenaCoins']);

        $paid = $activityPoints->releaseForm($this->user(), $this->form, [$this->student], (int) $data['studentPoints']);

        if ($paid > 0) {
            $this->dispatch('sfx', sound: 'coin');
        }
        $this->dispatch('toast', message: $paid > 0 ? 'SenaCoins entregues.' : 'Este aluno já recebeu os SenaCoins do formulário.');
    }

    public function render(ActivityPoints $activityPoints): View
    {
        $classroom = $this->form->classroom;

        Gate::authorize('manage', $classroom);

        $questions = collect($this->form->questions)->map(fn (array $question): array => [
            ...$question,
            'type' => FormQuestionType::from($question['type']),
        ]);

        $studentCount = $this->students()->count();
        $answeredCount = $this->responses()->count();
        $paid = $activityPoints->paidForm($this->form, $this->responses()->pluck('user_id'));

        return view('livewire.forms.results', [
            'classroom' => $classroom,
            'questions' => $questions,
            'hasText' => $questions->contains(fn (array $question) => $question['type']->isText()),
            'studentCount' => $studentCount,
            'answeredCount' => $answeredCount,
            'flaggedCount' => $this->responses()->where('flagged', true)->count(),
            'paid' => $paid,
            'waiting' => $answeredCount - count($paid),
            ...match (true) {
                $this->student !== null => $this->studentView(),
                $this->question !== null => $this->questionView(),
                $this->tab === 'alunos' => $this->rosterView(),
                default => ['summary' => $this->summary()],
            },
        ]);
    }

    /**
     * Tally every question in one pass over the answers, without keeping the texts in memory.
     *
     * @return list<array{answered: int, counts: list<int>, samples: list<array{name: string, text: string, flagged: bool, file: ?FormResponse}>}>
     */
    private function summary(): array
    {
        $summary = [];

        foreach ($this->form->questions as $question) {
            $summary[] = ['answered' => 0, 'counts' => array_fill(0, count($question['options']), 0), 'samples' => []];
        }

        foreach ($this->responses()->with('user:id,name')->lazyById(100) as $response) {
            foreach ($summary as $index => $tally) {
                $answer = $response->answers[$index] ?? null;

                if ($answer === null || $answer === [] || $answer === '') {
                    continue;
                }

                $summary[$index]['answered']++;

                $file = $response->fileAt($index);

                if (is_string($answer) || $file !== null) {
                    if (count($tally['samples']) < self::SAMPLE_TEXTS) {
                        $summary[$index]['samples'][] = [
                            'name' => $response->user->name,
                            'text' => $file === null ? Str::limit($answer, 280) : '',
                            'flagged' => $response->pasteSignalFor($index) !== null,
                            'file' => $file === null ? null : $response,
                        ];
                    }

                    continue;
                }

                foreach ((array) $answer as $option) {
                    if (isset($tally['counts'][$option])) {
                        $summary[$index]['counts'][$option]++;
                    }
                }
            }
        }

        return $summary;
    }

    /**
     * @return array{texts: LengthAwarePaginator<int, FormResponse>}
     */
    private function questionView(): array
    {
        abort_unless($this->isReadOneByOne($this->question), 404);

        return [
            'texts' => $this->responses()->with('user:id,name')->oldest('id')->paginate(10, pageName: 'textos'),
        ];
    }

    /**
     * @return array{selected: User, response: ?FormResponse}
     */
    private function studentView(): array
    {
        $selected = $this->students()->findOrFail($this->student);

        return [
            'selected' => $selected,
            'response' => $this->form->responses()->where('user_id', $selected->id)->first(),
        ];
    }

    /**
     * @return array{students: LengthAwarePaginator<int, User>, sent: Collection<int, FormResponse>}
     */
    private function rosterView(): array
    {
        $answered = fn (): HasMany => $this->form->responses()->select('user_id');

        $students = $this->students()
            ->when($this->filter === 'responderam', fn (Builder $query) => $query->whereIn('id', $answered()))
            ->when($this->filter === 'faltam', fn (Builder $query) => $query->whereNotIn('id', $answered()))
            ->when($this->filter === 'colagem', fn (Builder $query) => $query->whereIn('id', $answered()->where('flagged', true)))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(20, ['id', 'name'], 'alunos');

        return [
            'students' => $students,
            'sent' => $this->form->responses()
                ->whereIn('user_id', $students->pluck('id'))
                ->get(['id', 'user_id', 'flagged', 'created_at'])
                ->keyBy('user_id'),
        ];
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }

    /**
     * Texts and files are read answer by answer. Marked options are only counted.
     */
    private function isReadOneByOne(?int $index): bool
    {
        return FormQuestionType::tryFrom((string) ($this->form->questions[$index]['type'] ?? ''))?->hasOptions() === false;
    }

    /**
     * Students enrolled in the classroom of the form. Nobody else can be opened from this screen.
     *
     * @return Builder<User>
     */
    private function students(): Builder
    {
        return User::query()->whereIn('id', $this->form->classroom->activeEnrollments()->select('user_id'));
    }

    /**
     * Answers of the students who are still enrolled, so every count is out of the same roster.
     *
     * @return HasMany<FormResponse, Form>
     */
    private function responses(): HasMany
    {
        return $this->form->responses()->whereIn('user_id', $this->form->classroom->activeEnrollments()->select('user_id'));
    }
}
