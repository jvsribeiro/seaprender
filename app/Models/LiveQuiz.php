<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\LiveQuizFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['classroom_id', 'question_game_id', 'game_settings', 'title', 'questions', 'seconds_per_question', 'phase', 'question_index', 'question_ends_at'])]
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
        ];
    }

    /** @return BelongsTo<Classroom, $this> */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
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
}
