<?php

namespace App\Models;

use App\Enums\ClassroomStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The model's default attribute values.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'role' => 'student',
        'ai_enabled' => true,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ai_enabled' => 'boolean',
            'email_verified_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'must_change_password' => 'boolean',
            'password' => 'hashed',
            'role' => UserRole::class,
            'tours_seen' => 'array',
        ];
    }

    /**
     * How the site and the e-mails greet the person: "Ana" for "Ana Beatriz Souza".
     */
    public function firstName(): string
    {
        return str($this->name)->before(' ')->toString();
    }

    public function hasSeenTour(string $tour): bool
    {
        return in_array($tour, $this->tours_seen ?? [], true);
    }

    public function markTourSeen(string $tour): void
    {
        if (! $this->hasSeenTour($tour)) {
            $this->tours_seen = [...($this->tours_seen ?? []), $tour];
            $this->save();
        }
    }

    /**
     * @return HasMany<Classroom, $this>
     */
    public function taughtClassrooms(): HasMany
    {
        return $this->hasMany(Classroom::class, 'teacher_id');
    }

    /**
     * @return HasMany<Enrollment, $this>
     */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /**
     * @return BelongsToMany<Classroom, $this>
     */
    public function enrolledClassrooms(): BelongsToMany
    {
        return $this->belongsToMany(Classroom::class, 'enrollments')
            ->wherePivot('status', EnrollmentStatus::Active->value);
    }

    /**
     * @return BelongsToMany<Post, $this>
     */
    public function viewedPosts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class, 'post_views');
    }

    /**
     * @return HasMany<QuizAttempt, $this>
     */
    public function quizAttempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function isStudent(): bool
    {
        return $this->role === UserRole::Student;
    }

    public function isTeacher(): bool
    {
        return $this->role === UserRole::Teacher;
    }

    /**
     * Students see the Ranking only when a teacher turned it on in one of their running classes.
     */
    public function seesRanking(): bool
    {
        return ! $this->isStudent() || $this->enrolledClassrooms()
            ->where('classrooms.status', ClassroomStatus::Active->value)
            ->where('classrooms.ranking_enabled', true)
            ->exists();
    }
}
