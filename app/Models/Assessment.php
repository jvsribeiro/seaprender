<?php

namespace App\Models;

use App\Enums\AptitudeLevel;
use Database\Factories\AssessmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * One stop on the trail of a student: what the teacher saw on a given day, how far each aptitude went and what comes next.
 */
#[Fillable(['author_id', 'title', 'assessed_on', 'comment', 'next_step'])]
class Assessment extends Model
{
    /** @use HasFactory<AssessmentFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'assessed_on' => 'date',
            'acknowledged_at' => 'datetime',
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
    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * The aptitudes seen on that day, with the level in the pivot.
     *
     * @return BelongsToMany<Aptitude, $this>
     */
    public function aptitudes(): BelongsToMany
    {
        return $this->belongsToMany(Aptitude::class)->withPivot('level')->orderBy('position')->orderBy('aptitudes.id');
    }

    /**
     * Level of each aptitude seen on that day, keyed by aptitude id.
     *
     * @return array<int, AptitudeLevel>
     */
    public function levels(): array
    {
        return $this->aptitudes
            ->mapWithKeys(fn (Aptitude $aptitude): array => [$aptitude->id => AptitudeLevel::from((int) $aptitude->pivot->level)])
            ->all();
    }

    /**
     * Changes whenever the teacher changes what the student reads here, so a confirmation only counts for the text on
     * the screen of the student.
     */
    public function version(): string
    {
        $levels = $this->levels();
        ksort($levels);

        return md5(json_encode([$this->title, $this->assessed_on->toDateString(), $this->comment, $this->next_step, $levels], JSON_THROW_ON_ERROR));
    }
}
