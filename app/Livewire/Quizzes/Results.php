<?php

namespace App\Livewire\Quizzes;

use App\Actions\Classrooms\ActivityPoints;
use App\Enums\PointRule;
use App\Enums\PointTiming;
use App\Models\Enrollment;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Resultados do quiz')]
class Results extends Component
{
    #[Locked]
    public Quiz $quiz;

    public string $points = '';

    public string $pointsTiming = 'instant';

    public function mount(Quiz $quiz): void
    {
        Gate::authorize('manage', $quiz->classroom);

        $this->quiz = $quiz;
        $this->points = (string) $quiz->pointValue();
        $this->pointsTiming = $quiz->points_timing->value;
    }

    public function savePoints(ActivityPoints $activityPoints): void
    {
        $data = $this->validate([
            'points' => ['required', 'integer', 'between:0,'.PointRule::MAX_POINTS],
            'pointsTiming' => ['required', Rule::enum(PointTiming::class)],
        ], [], ['points' => 'SenaCoins', 'pointsTiming' => 'quando dar os SenaCoins']);

        $activityPoints->configure($this->user(), $this->quiz, (int) $data['points'], PointTiming::from($data['pointsTiming']));

        $this->quiz->refresh();
        $this->dispatch('toast', message: 'SenaCoins do quiz salvos.');
    }

    public function releasePoints(ActivityPoints $activityPoints): void
    {
        $paid = $activityPoints->releaseQuiz($this->user(), $this->quiz);

        $this->dispatch('sfx', sound: 'coin');
        $this->dispatch('toast', message: match ($paid) {
            0 => 'Todos que responderam já tinham recebido os SenaCoins.',
            1 => 'SenaCoins entregues a 1 aluno.',
            default => "SenaCoins entregues a {$paid} alunos.",
        });
    }

    public function render(ActivityPoints $activityPoints): View
    {
        Gate::authorize('manage', $this->quiz->classroom);

        $attempts = $this->quiz->attempts()->get()->keyBy('user_id');

        $students = $this->quiz->classroom->activeEnrollments()
            ->with('user:id,name')
            ->get()
            ->map(fn (Enrollment $enrollment) => $enrollment->user)
            ->sortBy('name');

        $paid = $activityPoints->paidQuiz($this->quiz, $attempts->keys());

        return view('livewire.quizzes.results', [
            'attempts' => $attempts,
            'students' => $students,
            'paid' => $paid,
            'waiting' => $students->filter(fn (User $student) => $attempts->has($student->id) && ! isset($paid[$student->id])
                && $this->quiz->pointsFor($attempts[$student->id]->score, $attempts[$student->id]->total) > 0)->count(),
            'questions' => $this->quiz->questions()->get()->map(fn (QuizQuestion $question) => [
                'prompt' => $question->prompt,
                'hits' => $attempts->filter(fn (QuizAttempt $attempt) => (int) ($attempt->answers[$question->id] ?? -1) === $question->correct_option)->count(),
            ]),
        ]);
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
