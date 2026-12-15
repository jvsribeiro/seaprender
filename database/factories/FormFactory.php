<?php

namespace Database\Factories;

use App\Enums\FormStatus;
use App\Models\Classroom;
use App\Models\Form;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Form>
 */
class FormFactory extends Factory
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
            'title' => 'Formulário '.fake()->unique()->numberBetween(100, 999),
            'status' => FormStatus::Draft,
            'questions' => [
                ['type' => 'choice', 'prompt' => 'Qual tag cria um link?', 'required' => true, 'options' => ['<a>', '<link>', '<href>']],
                ['type' => 'multiple', 'prompt' => 'Quais são linguagens de marcação?', 'required' => false, 'options' => ['HTML', 'XML', 'PHP']],
                ['type' => 'short', 'prompt' => 'O que significa HTML?', 'required' => true, 'options' => []],
                ['type' => 'essay', 'prompt' => 'Conte o que você aprendeu na aula.', 'required' => false, 'options' => []],
            ],
        ];
    }

    public function published(): static
    {
        return $this->state(['status' => FormStatus::Published, 'published_at' => now()]);
    }

    public function closed(): static
    {
        return $this->state(['status' => FormStatus::Closed, 'published_at' => now(), 'closed_at' => now()]);
    }

    /**
     * A single question that asks for a file.
     */
    public function askingForFile(bool $required = true): static
    {
        return $this->state(['questions' => [
            ['type' => 'file', 'prompt' => 'Envie o seu trabalho.', 'required' => $required, 'options' => []],
        ]]);
    }

    public function allowingPaste(): static
    {
        return $this->state(['allow_paste' => true]);
    }
}
