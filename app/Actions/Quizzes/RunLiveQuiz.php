<?php

namespace App\Actions\Quizzes;

use App\Actions\Classrooms\AwardAutomaticPoints;
use App\Actions\Posts\PublishPost;
use App\Actions\RecordAuditLog;
use App\Enums\PointRule;
use App\Enums\PointTiming;
use App\Enums\PostType;
use App\Enums\UserRole;
use App\Models\Classroom;
use App\Models\LiveQuiz;
use App\Models\Post;
use App\Models\QuestionGame;
use App\Models\QuizQuestion;
use App\Models\User;
use App\Notifications\ClassroomNotice;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use stdClass;

class RunLiveQuiz
{
    public function __construct(
        private RecordAuditLog $recordAuditLog,
        private PublishPost $publishPost,
        private AwardAutomaticPoints $awardAutomaticPoints,
    ) {}

    public function open(User $host, Classroom $classroom, int $quizId, int $seconds): LiveQuiz
    {
        Gate::forUser($host)->authorize('manage', $classroom);

        return DB::transaction(function () use ($host, $classroom, $quizId, $seconds) {
            $classroom = Classroom::query()->lockForUpdate()->findOrFail($classroom->id);
            $this->ensureActive($classroom);

            $existing = $this->activeRoom($classroom);
            if ($existing) {
                if ($existing->isQuestionGame()) {
                    throw ValidationException::withMessages(['room' => 'Encerre o jogo do Se Pergunta antes de abrir o quiz.']);
                }

                return $existing;
            }

            $quiz = $classroom->quizzes()->findOrFail($quizId);
            $questions = $quiz->questions()->get()->map(fn (QuizQuestion $question) => [
                'prompt' => $question->prompt,
                'options' => $question->options,
                'correct' => $question->correct_option,
                'explanation' => $question->explanation,
            ]);
            if ($questions->isEmpty()) {
                throw ValidationException::withMessages(['quizId' => 'Adicione perguntas ao quiz antes de abrir a sala.']);
            }

            return $this->createRoom($host, [
                'classroom_id' => $classroom->id,
                'title' => $quiz->title,
                'questions' => $questions->all(),
                'seconds_per_question' => $seconds,
                'point_settings' => LiveQuiz::storablePointSettings(null, $classroom),
            ]);

        });
    }

    public function openGame(User $host, Classroom $classroom, int $gameId, bool $publish): LiveQuiz
    {
        Gate::forUser($host)->authorize('manage', $classroom);

        return DB::transaction(function () use ($host, $classroom, $gameId, $publish) {
            $classroom = Classroom::query()->lockForUpdate()->findOrFail($classroom->id);
            $this->ensureActive($classroom);
            $game = QuestionGame::query()->where('classroom_id', $classroom->id)->findOrFail($gameId);
            $room = $this->activeRoom($classroom);

            if ($room && $room->question_game_id !== $game->id) {
                throw ValidationException::withMessages(['room' => 'Encerre a partida atual antes de abrir outro jogo.']);
            }

            $room ??= $this->createRoom($host, [
                'classroom_id' => $classroom->id,
                'question_game_id' => $game->id,
                'title' => $game->title,
                'questions' => $game->questions,
                'seconds_per_question' => $game->seconds_per_question,
                'game_settings' => ['theme' => $game->theme, 'topic' => $game->topic, 'intro' => $game->intro],
                'point_settings' => LiveQuiz::storablePointSettings($game->point_settings, $classroom),
            ]);

            if ($publish) {
                $this->publishInvitation($host, $room);
            }

            return $room;
        });
    }

    public function publishInvitation(User $host, LiveQuiz $room): Post
    {
        $room->refresh();
        $classroom = $room->classroom;
        Gate::forUser($host)->authorize('manage', $classroom);
        $this->ensureActive($classroom);

        return $this->publishPost->handle($host, $classroom, [
            'type' => PostType::LiveInvitation,
            'live_quiz_id' => $room->id,
            'title' => $room->title,
            'body' => $room->game_settings['intro'] ?? null,
        ]);
    }

    public function activeRoom(Classroom $classroom): ?LiveQuiz
    {
        return LiveQuiz::query()->where('classroom_id', $classroom->id)
            ->where('phase', '!=', LiveQuiz::FINISHED)->latest('id')->first(['id', 'title', 'question_game_id', 'game_settings']);
    }

    public function join(User $student, LiveQuiz $room): void
    {
        $this->authorizePlayer($student, $room);

        DB::transaction(function () use ($student, $room) {
            $room = LiveQuiz::query()->lockForUpdate()->findOrFail($room->id);
            $this->ensureActive($room->classroom);

            if ($room->phase === LiveQuiz::FINISHED) {
                return;
            }

            $this->players($room)->insertOrIgnore([
                'live_quiz_id' => $room->id,
                'user_id' => $student->id,
                'created_at' => now(),
            ]);
        });
    }

    /**
     * Register the one answer a player has in a round. The score comes from the server clock, never from the browser.
     */
    public function answer(User $student, LiveQuiz $room, int $round, int $choice): void
    {
        $this->authorizePlayer($student, $room);

        DB::transaction(function () use ($student, $room, $round, $choice) {
            $room = LiveQuiz::query()->lockForUpdate()->findOrFail($room->id);
            $this->ensureActive($room->classroom);

            $now = now();
            $phase = $room->currentPhase($now);
            if ($phase !== LiveQuiz::QUESTION || $room->question_index !== $round) {
                throw ValidationException::withMessages(['room' => $phase === LiveQuiz::COUNTDOWN && $room->question_index === $round
                    ? 'Aguarde o fim da contagem para responder.'
                    : 'O tempo desta pergunta acabou. Aguarde a próxima.']);
            }

            abort_unless($this->players($room)->where('user_id', $student->id)->exists(), 403);
            $question = $room->questions[$round];
            abort_unless(array_key_exists($choice, $question['options']), 422);

            $this->answers($room)->insertOrIgnore([
                'live_quiz_id' => $room->id,
                'user_id' => $student->id,
                'question_index' => $round,
                'choice' => $choice,
                'score' => $choice === (int) $question['correct'] ? $this->correctAnswerPoints($room, $student->id, $now) : 0,
                'created_at' => $now,
            ]);
        });
    }

    public function advance(User $host, LiveQuiz $room, int $round, string $phase): void
    {
        Gate::forUser($host)->authorize('manage', $room->classroom);

        DB::transaction(function () use ($host, $room, $round, $phase) {
            $room = LiveQuiz::query()->lockForUpdate()->findOrFail($room->id);
            $this->ensureActive($room->classroom);

            if (! in_array($phase, [LiveQuiz::LOBBY, LiveQuiz::QUESTION, LiveQuiz::REVEAL], true)
                || $room->question_index !== $round || $room->currentPhase() !== $phase) {
                return;
            }

            if ($phase === LiveQuiz::LOBBY && ! $this->players($room)->exists()) {
                throw ValidationException::withMessages(['room' => 'Espere pelo menos um aluno entrar na sala.']);
            }

            if ($phase === LiveQuiz::QUESTION) {
                $room->update(['phase' => LiveQuiz::REVEAL, 'question_ends_at' => null]);

                return;
            }

            $nextRound = $phase === LiveQuiz::LOBBY ? 0 : $round + 1;
            if ($nextRound >= count($room->questions)) {
                $this->finishRoom($host, $room);

                return;
            }

            $opensAt = $room->isQuestionGame() ? now()->ceilSecond()->addSeconds(LiveQuiz::COUNTDOWN_SECONDS) : now();
            $room->update([
                'phase' => LiveQuiz::QUESTION,
                'question_index' => $nextRound,
                'question_ends_at' => $opensAt->addSeconds($room->seconds_per_question),
            ]);
            if ($phase === LiveQuiz::LOBBY) {
                $this->recordAuditLog->handle($host, 'live_quiz.started', $room, ['title' => $room->title]);
            }
        });
    }

    public function finish(User $host, LiveQuiz $room): void
    {
        Gate::forUser($host)->authorize('manage', $room->classroom);

        DB::transaction(function () use ($host, $room) {
            $room = LiveQuiz::query()->lockForUpdate()->findOrFail($room->id);
            if ($room->phase !== LiveQuiz::FINISHED) {
                $this->finishRoom($host, $room);
            }
        });
    }

    public function players(LiveQuiz $room): Builder
    {
        return DB::table('live_quiz_players')->where('live_quiz_players.live_quiz_id', $room->id);
    }

    public function answers(LiveQuiz $room): Builder
    {
        return DB::table('live_quiz_answers')->where('live_quiz_answers.live_quiz_id', $room->id);
    }

    /**
     * Players ordered by points. Tied players share a position and the next one skips ahead (1º, 1º, 3º).
     *
     * @return Collection<int, stdClass> Rows with id, name, points, answers and rank.
     */
    public function ranking(LiveQuiz $room, ?int $limit = null): Collection
    {
        $scores = $this->answers($room)->select('user_id')
            ->selectRaw('sum(score) as points, count(*) as answers')->groupBy('user_id');

        $players = $this->players($room)->join('users', 'users.id', '=', 'live_quiz_players.user_id')
            ->leftJoinSub($scores, 'scores', 'scores.user_id', '=', 'users.id')
            ->select('users.id', 'users.name')
            ->selectRaw('coalesce(scores.points, 0) as points, coalesce(scores.answers, 0) as answers')
            ->orderByDesc('points')->orderBy('users.name')->orderBy('users.id')
            ->when($limit !== null, fn (Builder $query) => $query->limit($limit))->get();

        $rank = 0;
        $previousPoints = null;
        foreach ($players as $index => $player) {
            $player->points = (int) $player->points;
            $player->answers = (int) $player->answers;

            if ($previousPoints !== $player->points) {
                $rank = $index + 1;
                $previousPoints = $player->points;
            }

            $player->rank = $rank;
        }

        return $players;
    }

    /**
     * Total and position of one player, without the names or scores of anyone else.
     *
     * @return array{points: int, answers: int, position: int, players: int}
     */
    public function standing(LiveQuiz $room, int $studentId): array
    {
        $totals = $this->answers($room)->select('user_id')
            ->selectRaw('sum(score) as points, count(*) as answers')->groupBy('user_id')->get()->keyBy('user_id');
        $points = (int) ($totals->get($studentId)->points ?? 0);

        return [
            'points' => $points,
            'answers' => (int) ($totals->get($studentId)->answers ?? 0),
            'position' => 1 + $totals->filter(fn (stdClass $other): bool => (int) $other->points > $points)->count(),
            'players' => $this->players($room)->count(),
        ];
    }

    /**
     * Correct answers in a row that end at the given round. A wrong or missing answer breaks the streak.
     */
    public function streak(LiveQuiz $room, int $studentId, int $round): int
    {
        $scores = $this->answers($room)->where('user_id', $studentId)
            ->where('question_index', '<=', $round)->pluck('score', 'question_index');

        $streak = 0;
        while ($round >= 0 && (int) $scores->get($round, 0) > 0) {
            $streak++;
            $round--;
        }

        return $streak;
    }

    private function correctAnswerPoints(LiveQuiz $room, int $studentId, CarbonInterface $now): int
    {
        if (! $room->isQuestionGame()) {
            return LiveQuiz::QUIZ_POINTS;
        }

        return $room->speedPoints($now) + LiveQuiz::streakBonus($this->streak($room, $studentId, $room->question_index - 1));
    }

    /**
     * Show every question of a finished room with the right answer and the explanation, and tell the class.
     *
     * @throws ValidationException
     */
    public function publishAnswers(User $host, LiveQuiz $room): void
    {
        Gate::forUser($host)->authorize('manage', $room->classroom);

        DB::transaction(function () use ($host, $room) {
            $room = LiveQuiz::query()->lockForUpdate()->findOrFail($room->id);

            if ($room->phase !== LiveQuiz::FINISHED) {
                throw ValidationException::withMessages(['room' => 'Termine a partida antes de mostrar o gabarito.']);
            }

            if ($room->answers_published_at !== null) {
                return;
            }

            $room->update(['answers_published_at' => now()]);
            $this->recordAuditLog->handle($host, 'live_quiz.answers_published', $room, ['title' => $room->title]);

            $students = User::query()->where('role', UserRole::Student)
                ->whereIn('id', $room->classroom->activeEnrollments()->select('user_id'))->get();
            Notification::send($students, ClassroomNotice::answersPublished($room));
        });
    }

    /**
     * Hand out the shop points of a finished room whose teacher chose to release them by hand.     *
     *
     * @return int How many players received points.
     *
     * @throws ValidationException
     */
    public function releasePoints(User $host, LiveQuiz $room): int
    {
        Gate::forUser($host)->authorize('manage', $room->classroom);

        return DB::transaction(function () use ($host, $room) {
            $room = LiveQuiz::query()->lockForUpdate()->findOrFail($room->id);
            $this->ensureActive($room->classroom);

            if ($room->phase !== LiveQuiz::FINISHED) {
                throw ValidationException::withMessages(['room' => 'Termine a partida antes de dar os SenaCoins.']);
            }

            if ($room->points_granted_at !== null) {
                return 0;
            }

            $players = $this->grantShopPoints($room);
            $this->recordAuditLog->handle($host, 'live_quiz.points_released', $room, ['title' => $room->title, 'players' => $players]);

            return $players;
        });
    }

    private function finishRoom(User $host, LiveQuiz $room): void
    {
        $room->update(['phase' => LiveQuiz::FINISHED, 'question_ends_at' => null]);
        $this->recordAuditLog->handle($host, 'live_quiz.finished', $room, ['title' => $room->title]);

        if ($room->pointSettings()['timing'] === PointTiming::Instant) {
            $this->grantShopPoints($room);
        }
    }

    /**
     * Credit the points for taking part and for the podium, once per room, and tell each player once.
     *
     * The keys match the ones used before the teacher could choose the values, so a room is never paid twice.
     *
     * @return int How many players received points.
     */
    private function grantShopPoints(LiveQuiz $room): int
    {
        $classroom = $room->classroom;
        $room->update(['points_granted_at' => now()]);

        if (! $classroom->isActive()) {
            return 0;
        }

        $settings = $room->pointSettings();
        $podium = [1 => [PointRule::LiveFirst, $settings['first']], 2 => [PointRule::LiveSecond, $settings['second']], 3 => [PointRule::LiveThird, $settings['third']]];
        $enrolled = $classroom->activeEnrollments()->pluck('user_id')->flip();
        $rewarded = 0;

        foreach ($this->ranking($room) as $player) {
            if (! $enrolled->has($player->id) || $player->answers < 1) {
                continue;
            }

            $reason = 'Partida ao vivo · '.$room->title;
            $earned = $this->awardAutomaticPoints->grant($classroom, $player->id, $settings['played'], AwardAutomaticPoints::key(PointRule::LivePlayed, "live:{$room->id}"), $reason, notify: false);

            if ($player->points > 0 && isset($podium[$player->rank])) {
                [$rule, $bonus] = $podium[$player->rank];
                $reason .= " · {$player->rank}º lugar";
                $earned += $this->awardAutomaticPoints->grant($classroom, $player->id, $bonus, AwardAutomaticPoints::key($rule, "live:{$room->id}"), $reason, notify: false);
            }

            if ($earned > 0) {
                $rewarded++;
                User::query()->find($player->id)?->notify(ClassroomNotice::pointsEarned($classroom, $earned, $reason));
            }
        }

        return $rewarded;
    }

    /** @param array<string, mixed> $attributes */
    private function createRoom(User $host, array $attributes): LiveQuiz
    {
        $room = LiveQuiz::create($attributes);
        $this->recordAuditLog->handle($host, 'live_quiz.opened', $room, ['title' => $room->title]);

        return $room;
    }

    private function authorizePlayer(User $student, LiveQuiz $room): void
    {
        Gate::forUser($student)->authorize('view', $room->classroom);
        abort_unless($student->isStudent(), 403);
    }

    private function ensureActive(Classroom $classroom): void
    {
        if (! $classroom->isActive()) {
            throw ValidationException::withMessages(['room' => 'A turma foi encerrada.']);
        }
    }
}
