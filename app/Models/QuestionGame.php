<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['classroom_id', 'title', 'topic', 'intro', 'seconds_per_question', 'theme', 'questions', 'point_settings'])]
#[Hidden(['questions'])]
class QuestionGame extends Model
{
    protected function casts(): array
    {
        return [
            'theme' => 'array',
            'questions' => 'array',
            'point_settings' => 'array',
        ];
    }

    /**
     * Rooms opened from this game. Each room keeps its own copy of the questions.
     *
     * @return HasMany<LiveQuiz, $this>
     */
    public function rooms(): HasMany
    {
        return $this->hasMany(LiveQuiz::class);
    }
}
