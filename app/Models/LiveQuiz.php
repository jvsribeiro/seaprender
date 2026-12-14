<?php

namespace App\Models;

use App\Enums\PointRule;
use App\Enums\PointTiming;
use Carbon\CarbonInterface;
use Database\Factories\LiveQuizFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['classroom_id', 'question_game_id', 'game_settings', 'title', 'questions', 'seconds_per_question', 'phase', 'question_index', 'question_ends_at', 'point_settings', 'points_granted_at', 'answers_published_at'])]
#[Hidden(['questions'])]
class LiveQuiz extends Model
{
    /** @use HasFactory<LiveQuizFactory> */
    use HasFactory;

    public const LOBBY = 'lobby';

    public const QUESTION = 'question';

    public const COUNTDOWN = 'countdown';

    public const COUNTDOWN_SECONDS = 3;

    public const REVEAL = 'reveal';

    public const FINISHED = 'finished';

    /** Points of a correct answer in a plain live quiz. */
    public const QUIZ_POINTS = 100;

    /** Points of a Se Pergunta answer given the instant the question opens. */
    public const MAX_POINTS = 1000;

    /** Points of a Se Pergunta answer given as the timer runs out. */
    public const MIN_POINTS = 500;

    /** Bonus for each correct answer in a row, from the second one on. */
    public const STREAK_STEP = 100;

    public const MAX_STREAK_BONUS = 500;

    protected function casts(): array
    {
        return [
            'questions' => 'array',
            'game_settings' => 'array',
            'question_ends_at' => 'datetime',
            'point_settings' => 'array',
            'points_granted_at' => 'datetime',
            'answers_published_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Classroom, $this> */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    /**
     * Students who entered the room.
     *
     * @return BelongsToMany<User, $this>
     */
    public function players(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'live_quiz_players');
    }

    public function questionOpensAt(): ?CarbonInterface
    {
        return $this->isQuestionGame() ? $this->question_ends_at?->copy()->subSeconds($this->seconds_per_question) : null;
    }

    public function currentPhase(?CarbonInterface $now = null): string
    {
        if ($this->phase !== self::QUESTION) {
            return $this->phase;
        }

        $now ??= now();

        if ($this->questionOpensAt()?->gt($now)) {
            return self::COUNTDOWN;
        }

        if ($this->question_ends_at?->lte($now)) {
            return self::REVEAL;
        }

        return $this->phase;
    }

    public function isQuestionGame(): bool
    {
        return $this->game_settings !== null;
    }

    /**
     * Points of a correct Se Pergunta answer given at this moment: the faster, the closer to the maximum.
     */
    public function speedPoints(CarbonInterface $now): int
    {
        $window = max(1, $this->seconds_per_question) * 1000;
        $remaining = ($this->question_ends_at?->getTimestampMs() ?? 0) - $now->getTimestampMs();
        $remaining = max(0, min($window, $remaining));

        return self::MIN_POINTS + (int) round((self::MAX_POINTS - self::MIN_POINTS) * $remaining / $window);
    }

    /**
     * Bonus added to a correct answer that follows this many correct answers in a row.
     */
    public static function streakBonus(int $previousCorrectAnswers): int
    {
        return min(self::MAX_STREAK_BONUS, self::STREAK_STEP * max(0, $previousCorrectAnswers));
    }

    public function isLastQuestion(): bool
    {
        return $this->question_index + 1 >= count($this->questions);
    }

    /**
     * Shop points of the room: what the teacher chose for the game, or the classroom defaults for older rooms.
     *
     * @return array{played: int, first: int, second: int, third: int, timing: PointTiming}
     */
    public function pointSettings(): array
    {
        return self::resolvePointSettings($this->point_settings, $this->classroom);
    }

    /**
     * Shop points of a player: taking part needs one answer, the podium needs points.
     */
    public function shopPointsFor(int $answers, int $points, int $position): int
    {
        if ($answers < 1) {
            return 0;
        }

        $settings = $this->pointSettings();
        $podium = [1 => $settings['first'], 2 => $settings['second'], 3 => $settings['third']];

        return $settings['played'] + ($points > 0 ? ($podium[$position] ?? 0) : 0);
    }

    public function pointsArePending(): bool
    {
        return $this->phase === self::FINISHED && $this->points_granted_at === null && $this->pointSettings()['timing'] === PointTiming::Later;
    }

    /**
     * @param  array<string, mixed>|null  $settings
     * @return array{played: int, first: int, second: int, third: int, timing: PointTiming}
     */
    public static function resolvePointSettings(?array $settings, Classroom $classroom): array
    {
        $points = fn (string $key, PointRule $rule): int => max(0, min(PointRule::MAX_POINTS, (int) ($settings[$key] ?? $classroom->pointsFor($rule))));

        return [
            'played' => $points('played', PointRule::LivePlayed),
            'first' => $points('first', PointRule::LiveFirst),
            'second' => $points('second', PointRule::LiveSecond),
            'third' => $points('third', PointRule::LiveThird),
            'timing' => PointTiming::tryFrom((string) ($settings['timing'] ?? '')) ?? PointTiming::Instant,
        ];
    }

    /**
     * The settings in the shape stored on a game or a room.
     *
     * @param  array<string, mixed>|null  $settings
     * @return array{played: int, first: int, second: int, third: int, timing: string}
     */
    public static function storablePointSettings(?array $settings, Classroom $classroom): array
    {
        $resolved = self::resolvePointSettings($settings, $classroom);

        return [...$resolved, 'timing' => $resolved['timing']->value];
    }
}
