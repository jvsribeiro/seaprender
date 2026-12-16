<?php

namespace Database\Factories;

use App\Enums\AptitudeLevel;
use App\Models\Aptitude;
use App\Models\Assessment;
use App\Models\Classroom;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Assessment>
 */
class AssessmentFactory extends Factory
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
            'title' => 'Aula prática '.fake()->unique()->numberBetween(100, 999),
            'assessed_on' => today(),
            'comment' => 'Montou a página inteira e explicou o que fez.',
        ];
    }

    /**
     * The level the teacher marked in one aptitude. Call it once for each aptitude.
     */
    public function rating(Aptitude $aptitude, AptitudeLevel $level): static
    {
        return $this->hasAttached($aptitude, ['level' => $level->value]);
    }

    public function acknowledged(): static
    {
        return $this->state(['acknowledged_at' => now()]);
    }
}
