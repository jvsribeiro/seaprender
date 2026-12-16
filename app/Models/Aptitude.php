<?php

namespace App\Models;

use Database\Factories\AptitudeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Something the teacher observes in the students of a class, such as "Monta uma página a partir de um desenho".
 */
#[Fillable(['name', 'description', 'position', 'archived_at'])]
class Aptitude extends Model
{
    /** @use HasFactory<AptitudeFactory> */
    use HasFactory;

    /**
     * More than this and neither the teacher keeps up with the assessments nor the map can be read.
     */
    public const MAX_PER_CLASSROOM = 10;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'archived_at' => 'datetime',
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
     * @return BelongsToMany<Assessment, $this>
     */
    public function assessments(): BelongsToMany
    {
        return $this->belongsToMany(Assessment::class)->withPivot('level');
    }

    /**
     * Limit the query to the aptitudes the teacher still assesses, in the order the teacher gave them.
     *
     * @param  Builder<Aptitude>  $query
     */
    #[Scope]
    protected function inUse(Builder $query): void
    {
        $query->whereNull('archived_at')->orderBy('position')->orderBy('id');
    }
}
