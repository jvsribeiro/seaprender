<?php

namespace App\Models;

use App\Enums\PostType;
use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property list<array{front: string, back: string}>|null $cards Deck of a post of review cards.
 */
#[Fillable(['author_id', 'subject_id', 'quiz_id', 'live_quiz_id', 'form_id', 'tool_key', 'type', 'title', 'body', 'url', 'file_path', 'file_name', 'due_on', 'poll_options', 'cards', 'interaction_points', 'counts_as_activity'])]
class Post extends Model
{
    /** @use HasFactory<PostFactory> */
    use HasFactory;

    /**
     * Reactions a classroom member can leave on a post. Each member keeps one reaction per post.
     *
     * @var array<string, array{label: string, emoji: string}>
     */
    public const REACTIONS = [
        'star' => ['label' => 'Curti', 'emoji' => '⭐'],
        'heart' => ['label' => 'Amei', 'emoji' => '❤️'],
        'clap' => ['label' => 'Parabéns', 'emoji' => '👏'],
        'idea' => ['label' => 'Entendi', 'emoji' => '💡'],
        'doubt' => ['label' => 'Tenho dúvida', 'emoji' => '🤔'],
    ];

    public const MAX_PINNED = 3;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'due_on' => 'date',
            'closed_at' => 'datetime',
            'pinned_at' => 'datetime',
            'comments_locked' => 'boolean',
            'poll_options' => 'array',
            'cards' => 'array',
            'interaction_points' => 'integer',
            'counts_as_activity' => 'boolean',
            'type' => PostType::class,
        ];
    }

    /**
     * An activity without questions, such as a reading or an exercise on paper: the student says when it is done.
     */
    public function isCheckedOffByStudent(): bool
    {
        return $this->counts_as_activity && $this->type->isCheckedOffByStudent();
    }

    /**
     * The address to send outside the app: the quiz, form or match itself, or the place of the post on the mural.
     */
    public function shareUrl(): string
    {
        return match (true) {
            $this->quiz_id !== null => route('quizzes.show', $this->quiz_id),
            $this->form_id !== null => route('forms.show', $this->form_id),
            $this->live_quiz_id !== null => route('quizzes.live', $this->live_quiz_id),
            default => route('posts.show', $this),
        };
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
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /**
     * @return BelongsTo<Quiz, $this>
     */
    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    /** @return BelongsTo<LiveQuiz, $this> */
    public function liveQuiz(): BelongsTo
    {
        return $this->belongsTo(LiveQuiz::class);
    }

    /**
     * @return BelongsTo<Form, $this>
     */
    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    /**
     * @return HasMany<PostComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(PostComment::class);
    }

    /**
     * @return HasMany<PostQuestion, $this>
     */
    public function questions(): HasMany
    {
        return $this->hasMany(PostQuestion::class);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function likers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'post_likes')->withPivot('reaction');
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function viewers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'post_views');
    }
}
