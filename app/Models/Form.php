<?php

namespace App\Models;

use App\Enums\FormStatus;
use App\Enums\PointRule;
use App\Enums\PointTiming;
use Database\Factories\FormFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property list<array{type: string, prompt: string, required: bool, options: list<string>}> $questions
 */
#[Fillable(['author_id', 'title', 'description', 'questions', 'allow_paste', 'points', 'points_timing'])]
class Form extends Model
{
    /** @use HasFactory<FormFactory> */
    use HasFactory;

    public const MAX_QUESTIONS = 30;

    /**
     * The model's default attribute values.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'draft',
        'allow_paste' => false,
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
            'questions' => 'array',
            'allow_paste' => 'boolean',
            'published_at' => 'datetime',
            'closed_at' => 'datetime',
            'status' => FormStatus::class,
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
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * @return HasMany<FormResponse, $this>
     */
    public function responses(): HasMany
    {
        return $this->hasMany(FormResponse::class);
    }

    public function isDraft(): bool
    {
        return $this->status === FormStatus::Draft;
    }

    public function isPublished(): bool
    {
        return $this->status === FormStatus::Published;
    }

    public function isClosed(): bool
    {
        return $this->status === FormStatus::Closed;
    }

    /**
     * Points for each student who sends the form. A form saved before points existed is worth the classroom default.
     */
    public function pointValue(): int
    {
        return $this->points ?? $this->classroom->pointsFor(PointRule::FormSubmitted);
    }
}
