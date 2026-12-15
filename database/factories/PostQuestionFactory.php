<?php

namespace Database\Factories;

use App\Enums\PostType;
use App\Models\Post;
use App\Models\PostQuestion;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PostQuestion>
 */
class PostQuestionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'post_id' => Post::factory()->state(['type' => PostType::QuestionBox]),
            'user_id' => User::factory(),
            'body' => 'Dúvida '.fake()->unique()->numberBetween(100, 999),
        ];
    }

    public function answered(): static
    {
        return $this->state(['answer' => 'O href guarda o destino do link.', 'answered_at' => now()]);
    }
}
