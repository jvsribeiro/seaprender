<?php

namespace App\Livewire\Quizzes;

use App\Actions\Classrooms\ActivityPoints;
use App\Actions\Quizzes\SubmitQuizAttempt;
use App\Enums\PointTiming;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Quiz')]
class Play extends Component
{
    #[Locked]
    public Quiz $quiz;

    /** @var array<int, int|string|null> */
    public array $answers = [];

    public function mount(Quiz $quiz): void
    {
        Gate::authorize('view', $quiz->classroom);

        abort_unless($quiz->isPublished() || Gate::allows('manage', $quiz->classroom), 404);

        $this->quiz = $quiz;
    }

    public function submit(SubmitQuizAttempt $submitQuizAttempt): void
    {
        Gate::authorize('view', $this->quiz->classroom);

        abort_unless($this->quiz->isPublished() && $this->user()->isStudent(), 403);

        $attempt = $submitQuizAttempt->handle($this->user(), $this->quiz, $this->answers);
        $points = $this->quiz->points_timing === PointTiming::Instant ? $this->quiz->pointsFor($attempt->score, $attempt->total) : 0;

        $this->dispatch('activities-changed');
        $this->dispatch('sfx', sound: $attempt->score === $attempt->total ? 'win' : 'success');
        if ($points > 0) {
            $this->dispatch('points-earned');
        }
        $this->dispatch('toast', message: $points > 0 ? 'Respostas enviadas. Você ganhou '.$points.($points === 1 ? ' SenaCoin.' : ' SenaCoins.') : 'Respostas enviadas.');
    }

    public function render(ActivityPoints $activityPoints): View
    {
        $attempt = $this->quiz->attempts()->where('user_id', $this->user()->id)->first();

        return view('livewire.quizzes.play', [
            'attempt' => $attempt,
            'pointValue' => $this->quiz->pointValue(),
            'earned' => $attempt ? $this->quiz->pointsFor($attempt->score, $attempt->total) : 0,
            'paid' => $attempt === null ? null : $activityPoints->paidQuiz($this->quiz, [$attempt->user_id])[$attempt->user_id] ?? null,
            'canManage' => Gate::allows('manage', $this->quiz->classroom),
            'questions' => $this->quiz->questions()->get(),
        ])->title($this->quiz->title);
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
