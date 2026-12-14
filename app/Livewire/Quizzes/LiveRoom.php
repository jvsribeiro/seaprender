<?php

namespace App\Livewire\Quizzes;

use App\Actions\Quizzes\RunLiveQuiz;
use App\Enums\PointRule;
use App\Models\LiveQuiz;
use App\Models\User;
use App\Support\ClassroomDisplayName;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;
use stdClass;

class LiveRoom extends Component
{
    private const LOBBY_NAMES = 60;

    private const PARTIAL_RANKING = 5;

    private const FINAL_RANKING = 10;

    #[Locked]
    public LiveQuiz $liveQuiz;

    public function mount(LiveQuiz $liveQuiz): void
    {
        $this->liveQuiz = $liveQuiz;
    }

    public function join(RunLiveQuiz $runner): void
    {
        $runner->join($this->user(), $this->liveQuiz);
    }

    public function answer(int $round, int $choice, RunLiveQuiz $runner): void
    {
        $runner->answer($this->user(), $this->liveQuiz, $round, $choice);
    }

    public function advance(int $round, string $phase, RunLiveQuiz $runner): void
    {
        $runner->advance($this->user(), $this->liveQuiz, $round, $phase);
    }

    public function finish(RunLiveQuiz $runner): void
    {
        $runner->finish($this->user(), $this->liveQuiz);
    }

    public function publishToMural(RunLiveQuiz $runner): void
    {
        $runner->publishInvitation($this->user(), $this->liveQuiz);
        $this->dispatch('toast', message: 'Partida publicada no mural.');
    }

    public function render(RunLiveQuiz $runner): View
    {
        $room = $this->liveQuiz->refresh();
        $classroom = $room->classroom;
        Gate::authorize('view', $classroom);

        $now = now();
        $phase = $room->currentPhase($now);
        $phaseDeadline = match ($phase) {
            LiveQuiz::COUNTDOWN => $room->questionOpensAt(),
            LiveQuiz::QUESTION => $room->question_ends_at,
            default => null,
        };
        $remainingMilliseconds = max(0, ($phaseDeadline?->getTimestampMs() ?? 0) - $now->getTimestampMs());
        $user = $this->user();
        $canManage = Gate::allows('manage', $classroom);
        $isPlayer = $user->isStudent() && $runner->players($room)->where('user_id', $user->id)->exists();
        $game = $room->isQuestionGame();
        $revealed = $phase === LiveQuiz::REVEAL;
        $finished = $phase === LiveQuiz::FINISHED;

        $roundAnswers = $runner->answers($room)->where('question_index', $room->question_index);
        $choiceCounts = $revealed
            ? (clone $roundAnswers)->select('choice')->selectRaw('count(*) as answers')->groupBy('choice')->pluck('answers', 'choice')
            : collect();

        $question = in_array($phase, [LiveQuiz::QUESTION, LiveQuiz::REVEAL], true) ? $room->questions[$room->question_index] : null;
        $ownRound = $isPlayer && $question ? (clone $roundAnswers)->where('user_id', $user->id)->first(['choice', 'score']) : null;

        // The result of the round and the totals stay on the server until the reveal: a score would give the answer away.
        $roundResult = $isPlayer && $revealed ? $this->roundResult($runner, $room, $user->id, $question, $ownRound) : null;
        $standing = $isPlayer && ($revealed || $finished) ? $runner->standing($room, $user->id) : null;

        if ($phase === LiveQuiz::QUESTION) {
            unset($question['correct'], $question['explanation']);
        }

        return view($game ? 'livewire.quizzes.se-pergunta-room' : 'livewire.quizzes.live-room', [
            'room' => $room,
            'classroom' => $classroom,
            'theme' => $game ? $room->game_settings['theme'] : $classroom->theme(),
            'publication' => $canManage ? $classroom->posts()->where('live_quiz_id', $room->id)->value('id') : null,
            'phase' => $phase,
            'question' => $question,
            'canManage' => $canManage,
            'isPlayer' => $isPlayer,
            'canJoin' => $user->isStudent() && $classroom->isActive() && ! $finished,
            'playerCount' => $runner->players($room)->count(),
            'lobbyPlayers' => $canManage && $phase === LiveQuiz::LOBBY
                ? $runner->players($room)->join('users', 'users.id', '=', 'live_quiz_players.user_id')
                    ->orderBy('live_quiz_players.created_at')->orderBy('users.id')->limit(self::LOBBY_NAMES)
                    ->pluck('users.name', 'users.id')->map(ClassroomDisplayName::abbreviate(...))
                : collect(),
            'shopReward' => $finished && $standing && $classroom->isActive()
                ? collect($runner->shopRules($standing['answers'], $standing['points'], $standing['position']))
                    ->sum(fn (PointRule $rule): int => $classroom->pointsFor($rule))
                : 0,
            'secondsLeft' => (int) ceil($remainingMilliseconds / 1000),
            'phaseDeadline' => $phaseDeadline?->getTimestampMs() ?? 0,
            'clockTimestamp' => $now->getTimestampMs(),
            'ownAnswer' => $ownRound === null ? null : (int) $ownRound->choice,
            'answered' => $canManage && $phase === LiveQuiz::QUESTION ? $roundAnswers->count() : $choiceCounts->sum(),
            'choiceCounts' => $choiceCounts,
            'roundResult' => $roundResult,
            'standing' => $standing,
            'rankings' => $canManage && ($finished || ($game && $revealed && ! $room->isLastQuestion()))
                ? $runner->ranking($room, $finished ? self::FINAL_RANKING : self::PARTIAL_RANKING)
                : collect(),
            'ownScore' => $finished ? $standing['points'] ?? null : null,
        ])->title(($game ? 'Se Pergunta' : 'Ao vivo').' · '.$room->title);
    }

    /**
     * What the player sees once the answer key is out.
     *
     * @param  array{prompt: string, options: list<string>, correct: int, explanation: ?string}  $question
     * @return array{outcome: 'correct'|'wrong'|'timeout', points: int, bonus: int, streak: int}
     */
    private function roundResult(RunLiveQuiz $runner, LiveQuiz $room, int $userId, array $question, ?stdClass $ownRound): array
    {
        $correct = $ownRound !== null && (int) $ownRound->choice === (int) $question['correct'];
        $streak = $correct ? $runner->streak($room, $userId, $room->question_index) : 0;

        return [
            'outcome' => match (true) {
                $ownRound === null => 'timeout',
                $correct => 'correct',
                default => 'wrong',
            },
            'points' => (int) ($ownRound->score ?? 0),
            'bonus' => $correct && $room->isQuestionGame() ? LiveQuiz::streakBonus($streak - 1) : 0,
            'streak' => $streak,
        ];
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
