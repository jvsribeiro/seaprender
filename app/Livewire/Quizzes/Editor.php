<?php

namespace App\Livewire\Quizzes;

use App\Actions\Quizzes\PublishQuiz;
use App\Actions\Quizzes\SaveQuiz;
use App\Enums\PointRule;
use App\Enums\PointTiming;
use App\Models\Classroom;
use App\Models\Quiz;
use App\Models\QuizQuestion;
use App\Models\User;
use App\Support\Ai\AssistantAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Title('Quiz')]
class Editor extends Component
{
    use DraftsQuestionsWithAi, EditsQuestions, WithFileUploads;

    #[Locked]
    public int $classroomId;

    #[Locked]
    public ?int $quizId = null;

    public string $title = '';

    public string $description = '';

    public string $subjectId = '';

    public string $points = '';

    public string $pointsTiming = 'instant';

    public function mount(?Classroom $classroom = null, ?Quiz $quiz = null): void
    {
        $classroom = $quiz?->exists ? $quiz->classroom : $classroom;

        Gate::authorize('manage', $classroom);

        $this->classroomId = $classroom->id;

        if (! $quiz?->exists) {
            $this->points = (string) $classroom->pointsFor(PointRule::QuizCompleted);
            $this->addQuestion();

            return;
        }

        $this->quizId = $quiz->id;
        $this->title = $quiz->title;
        $this->description = (string) $quiz->description;
        $this->subjectId = (string) $quiz->subject_id;
        $this->points = (string) $quiz->pointValue();
        $this->pointsTiming = $quiz->points_timing->value;
        $this->questions = $quiz->questions->map(fn (QuizQuestion $question) => [
            'prompt' => $question->prompt,
            'options' => $question->options,
            'correct' => $question->correct_option,
            'explanation' => (string) $question->explanation,
        ])->all();
    }

    public function saveDraft(SaveQuiz $saveQuiz): void
    {
        $this->persist($saveQuiz);

        session()->put('toast', 'Rascunho salvo.');

        $this->returnToClassroom();
    }

    public function saveAndPublish(SaveQuiz $saveQuiz, PublishQuiz $publishQuiz): void
    {
        $quiz = $this->persist($saveQuiz);

        $publishQuiz->handle($this->user(), $quiz);

        session()->put('toast', 'Quiz publicado no mural.');
        session()->put('toast-link', route('quizzes.show', $quiz));

        $this->returnToClassroom();
    }

    public function render(AssistantAccess $access): View
    {
        return view('livewire.quizzes.editor', [
            'classroom' => $this->classroom(),
            'subjects' => $this->classroom()->subjects()->orderBy('name')->get(),
            'aiEnabled' => $access->isOnFor($this->user()),
            'aiAvailable' => $access->allows($this->user()),
            'maxOptions' => self::MAX_OPTIONS,
        ]);
    }

    private function persist(SaveQuiz $saveQuiz): Quiz
    {
        $classroom = $this->classroom();

        Gate::authorize('manage', $classroom);

        $this->validate([
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'subjectId' => ['nullable', Rule::exists('subjects', 'id')->where('classroom_id', $classroom->id)],
            'points' => ['required', 'integer', 'between:0,'.PointRule::MAX_POINTS],
            'pointsTiming' => ['required', Rule::enum(PointTiming::class)],
            ...$this->questionRules(),
        ], $this->questionMessages(), [
            'title' => 'título',
            'description' => 'descrição',
            'subjectId' => 'matéria',
            'points' => 'SenaCoins',
            'pointsTiming' => 'quando dar os SenaCoins',
            ...$this->questionLabels(),
        ]);

        $quiz = $saveQuiz->handle(
            $this->user(),
            $classroom,
            $this->quizId ? $classroom->quizzes()->findOrFail($this->quizId) : null,
            [
                'title' => $this->title,
                'description' => $this->description ?: null,
                'subject_id' => $this->subjectId ? (int) $this->subjectId : null,
                'points' => (int) $this->points,
                'points_timing' => PointTiming::from($this->pointsTiming),
            ],
            $this->questions,
        );

        $this->quizId = $quiz->id;

        return $quiz;
    }

    private function returnToClassroom(): void
    {
        $this->redirect(route('classrooms.show', [$this->classroomId, 'aba' => 'quizzes']), navigate: true);
    }

    protected function assistantClassroom(): Classroom
    {
        return $this->classroom();
    }

    private function classroom(): Classroom
    {
        return Classroom::findOrFail($this->classroomId);
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
