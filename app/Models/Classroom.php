<?php

namespace App\Models;

use App\Enums\ClassroomStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\PointRule;
use App\Support\ClassroomTheme;
use Database\Factories\ClassroomFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'course', 'curricular_unit', 'period', 'starts_on', 'ends_on', 'is_public', 'trail_enabled', 'theme_palette', 'theme_pattern', 'theme_base', 'theme_accent'])]
class Classroom extends Model
{
    /** @use HasFactory<ClassroomFactory> */
    use HasFactory;

    /**
     * The model's default attribute values.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'active',
        'is_public' => false,
        'trail_enabled' => true,
    ];

    /**
     * Reasons the teacher grants with one click in the shop, until the classroom saves its own list.
     *
     * @var list<array{label: string, points: int}>
     */
    public const DEFAULT_POINT_PRESETS = [
        ['label' => 'Participou da aula', 'points' => 5],
        ['label' => 'Ajudou um colega', 'points' => 5],
        ['label' => 'Entregou a atividade', 'points' => 10],
        ['label' => 'Fez a tarefa de casa', 'points' => 10],
        ['label' => 'Apresentou para a turma', 'points' => 10],
        ['label' => 'Destaque da aula', 'points' => 15],
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'status' => ClassroomStatus::class,
            'is_public' => 'boolean',
            'point_rules' => 'array',
            'point_presets' => 'array',
            'shop_open' => 'boolean',
            'ranking_enabled' => 'boolean',
            'trail_enabled' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    /**
     * @return HasMany<Enrollment, $this>
     */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /**
     * @return HasMany<Enrollment, $this>
     */
    public function activeEnrollments(): HasMany
    {
        return $this->enrollments()->where('status', EnrollmentStatus::Active);
    }

    /** @return HasMany<Enrollment, $this> */
    public function pendingEnrollments(): HasMany
    {
        return $this->enrollments()->where('status', EnrollmentStatus::Pending);
    }

    /**
     * @return HasMany<Post, $this>
     */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    /**
     * @return HasMany<Quiz, $this>
     */
    public function quizzes(): HasMany
    {
        return $this->hasMany(Quiz::class);
    }

    /**
     * @return HasMany<Subject, $this>
     */
    public function subjects(): HasMany
    {
        return $this->hasMany(Subject::class);
    }

    public function isActive(): bool
    {
        return $this->status === ClassroomStatus::Active;
    }

    /**
     * @return HasMany<Form, $this>
     */
    public function forms(): HasMany
    {
        return $this->hasMany(Form::class);
    }

    /**
     * @return HasMany<Aptitude, $this>
     */
    public function aptitudes(): HasMany
    {
        return $this->hasMany(Aptitude::class);
    }

    /**
     * @return HasMany<Assessment, $this>
     */
    public function assessments(): HasMany
    {
        return $this->hasMany(Assessment::class);
    }

    /**
     * @return HasMany<FinalReview, $this>
     */
    public function finalReviews(): HasMany
    {
        return $this->hasMany(FinalReview::class);
    }

    /**
     * Points of every automatic rule. A rule the teacher never changed keeps its default.
     *
     * @return array<string, int>
     */
    public function pointRules(): array
    {
        $rules = [];

        foreach (PointRule::cases() as $rule) {
            $rules[$rule->value] = (int) ($this->point_rules[$rule->value] ?? $rule->defaultPoints());
        }

        return $rules;
    }

    public function pointsFor(PointRule $rule): int
    {
        return $this->pointRules()[$rule->value];
    }

    /**
     * @return list<array{label: string, points: int}>
     */
    public function pointPresets(): array
    {
        return $this->point_presets ?? self::DEFAULT_POINT_PRESETS;
    }

    /** @return array{palette: string, label: string, base: string, accent: string, pattern: string, sprite: string} */
    public function theme(): array
    {
        return ClassroomTheme::resolve(
            $this->theme_palette ?? ClassroomTheme::ROTATION[($this->id ?? 0) % count(ClassroomTheme::ROTATION)],
            $this->theme_pattern,
            $this->theme_base,
            $this->theme_accent,
        );
    }

    /**
     * Limit the query to the classrooms the user may open.
     *
     * @param  Builder<Classroom>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        if ($user->isAdmin()) {
            return;
        }

        $query->where(function (Builder $query) use ($user) {
            if ($user->isTeacher()) {
                $query->where('teacher_id', $user->id);
            }

            $query->orWhereHas('activeEnrollments', fn (Builder $enrollments) => $enrollments->where('user_id', $user->id));
        });
    }
}
