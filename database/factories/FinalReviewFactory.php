<?php

namespace Database\Factories;

use App\Models\Aptitude;
use App\Models\Classroom;
use App\Models\FinalReview;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FinalReview>
 */
class FinalReviewFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'classroom_id' => Classroom::factory(),
            'user_id' => User::factory(),
            'opinion' => 'Terminou a turma montando páginas sem ajuda.',
            'aptitude_ids' => fn (array $attributes): array => Aptitude::query()->where('classroom_id', $attributes['classroom_id'])->inUse()->pluck('id')->all(),
            'activities_done' => 3,
            'activities_total' => 4,
        ];
    }
}
