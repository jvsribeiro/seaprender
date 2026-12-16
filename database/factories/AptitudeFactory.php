<?php

namespace Database\Factories;

use App\Models\Aptitude;
use App\Models\Classroom;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Aptitude>
 */
class AptitudeFactory extends Factory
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
            'name' => 'Aptidão '.fake()->unique()->numberBetween(100, 999),
            'description' => 'Resolve uma situação prática da aula.',
            'position' => 0,
        ];
    }

    public function archived(): static
    {
        return $this->state(['archived_at' => now()]);
    }
}
