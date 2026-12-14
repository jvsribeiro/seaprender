<?php

namespace Database\Factories;

use App\Models\Form;
use App\Models\FormResponse;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FormResponse>
 */
class FormResponseFactory extends Factory
{
    /**
     * Define the model's default state. The answers match the questions of the form factory.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'form_id' => Form::factory()->published(),
            'user_id' => User::factory(),
            'answers' => [0, [0, 1], 'Linguagem de marcação de hipertexto', null],
            'typing' => [null, null, ['typed' => 40, 'blocked' => 0], ['typed' => 0, 'blocked' => 0]],
            'flagged' => false,
        ];
    }

    public function flagged(): static
    {
        return $this->state([
            'typing' => [null, null, ['typed' => 0, 'blocked' => 2], ['typed' => 0, 'blocked' => 0]],
            'flagged' => true,
        ]);
    }
}
