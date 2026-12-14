<?php

namespace App\Models;

use App\Enums\PointRule;
use App\Enums\PointTiming;
use App\Enums\QuizStatus;
use Database\Factories\QuizFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['author_id', 'subject_id', 'title', 'description', 'points', 'points_timing'])]
class Quiz extends Model
{
    /** @use HasFactory<QuizFactory> */
    use HasFactory;

    /**
     * The model's default attribute values.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'draft',
        'points_timing' => 'instant',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'status' => QuizStatus::class,
            'points' => 'integer',
            'points_timing' => PointTiming::class,
        ];
    }

    /**
     * @return BelongsTo<Classroom, $this>
     */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /**
     * @return HasMany<QuizQuestion, $this>
     */
    public function questions(): HasMany
    {
        return $this->hasMany(QuizQuestion::class)->orderBy('position');
    }

    /**
     * @return HasMany<QuizAttempt, $this>
     */
    public function attempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class);
    }

    public function isPublished(): bool
    {
        return $this->status === QuizStatus::Published;
    }

    /**
     * Points of the whole quiz. A quiz saved before points existed is worth the classroom default.
     */
    public function pointValue(): int
    {
        return $this->points ?? $this->classroom->pointsFor(PointRule::QuizCompleted);
    }

    /**
     * The share of the quiz value that matches the correct answers, as a grade: 8 of 10 right in a quiz worth 10 gives 8.
     */
    public function pointsFor(int $score, int $total): int
    {
        return $total > 0 ? (int) round($this->pointValue() * max(0, min($score, $total)) / $total) : 0;
    }
}
