<?php

namespace App\Models;

use Database\Factories\FinalReviewFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The end of the trail: the opinion of the teacher that turns the report of a student into the final one.
 *
 * While it exists nobody changes the assessments of the student, so the report keeps saying what was delivered.
 * The participation and the list of aptitudes, in order, are copied for the same reason: the class may still gain or
 * lose activities and aptitudes.
 */
#[Fillable(['author_id', 'opinion', 'next_step', 'aptitude_ids', 'activities_done', 'activities_total'])]
class FinalReview extends Model
{
    /** @use HasFactory<FinalReviewFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'aptitude_ids' => 'array',
            'activities_done' => 'integer',
            'activities_total' => 'integer',
            'acknowledged_at' => 'datetime',
        ];
    }

    /**
     * Changes whenever the teacher corrects the opinion or delivers the report again, so a confirmation only counts for
     * the report on the screen of the student.
     */
    public function version(): string
    {
        return md5(json_encode([$this->id, $this->opinion, $this->next_step], JSON_THROW_ON_ERROR));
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
}
