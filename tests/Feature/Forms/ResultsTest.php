<?php

namespace Tests\Feature\Forms;

use App\Livewire\Forms\Results;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Form;
use App\Models\FormResponse;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ResultsTest extends TestCase
{
    use RefreshDatabase;

    public function test_results_separate_who_answered_from_who_is_missing(): void
    {
        $form = Form::factory()->published()->create();
        FormResponse::factory()->for($form)->for($this->enroll($form, 'Ana Lima'))->create();
        $this->enroll($form, 'Bruno Reis');

        Livewire::actingAs($form->classroom->teacher)->test(Results::class, ['form' => $form])
            ->assertSee('1 de 2')
            ->call('show', 'alunos')
            ->assertSeeHtmlInOrder(['Ana Lima', 'Enviou em', 'Bruno Reis', 'Não respondeu'])
            ->call('filterBy', 'faltam')
            ->assertSee('Bruno Reis')
            ->assertDontSee('Ana Lima');
    }

    public function test_teacher_opens_the_results_page(): void
    {
        $form = Form::factory()->published()->create(['title' => 'Revisão de HTML']);

        $this->actingAs($form->classroom->teacher)->get(route('forms.results', $form))
            ->assertOk()
            ->assertSeeInOrder(['Revisão de HTML', 'Ninguém respondeu ainda', 'Qual tag cria um link?']);
    }

    public function test_summary_counts_the_marked_options_of_enrolled_students(): void
    {
        $form = Form::factory()->published()->create();
        FormResponse::factory()->for($form)->for($this->enroll($form, 'Ana Lima'))->create(['answers' => [0, [0, 1], 'Texto da Ana', null]]);
        FormResponse::factory()->for($form)->for($this->enroll($form, 'Bruno Reis'))->create(['answers' => [2, [1], 'Texto do Bruno', null]]);
        FormResponse::factory()->for($form)->create(['answers' => [1, [2], 'Texto de quem saiu da turma', null]]);

        Livewire::actingAs($form->classroom->teacher)->test(Results::class, ['form' => $form])
            ->assertViewHas('summary', fn (array $summary): bool => $summary[0]['counts'] === [1, 0, 1]
                && $summary[1]['counts'] === [1, 2, 0]
                && $summary[2]['answered'] === 2
                && $summary[3]['answered'] === 0)
            ->assertSee('Texto da Ana')
            ->assertDontSee('Texto de quem saiu da turma');
    }

    public function test_flagged_answer_shows_why_it_looks_pasted(): void
    {
        $form = Form::factory()->published()->create();
        $student = $this->enroll($form, 'Ana Lima');
        FormResponse::factory()->flagged()->for($form)->for($student)->create();

        Livewire::actingAs($form->classroom->teacher)->test(Results::class, ['form' => $form])
            ->assertViewHas('flaggedCount', 1)
            ->call('openStudent', $student->id)
            ->assertSee('Linguagem de marcação de hipertexto')
            ->assertSee('O navegador bloqueou 2 tentativas de colar texto.');
    }

    public function test_text_answers_of_a_question_come_with_the_student_name(): void
    {
        $form = Form::factory()->published()->create();
        FormResponse::factory()->for($form)->for($this->enroll($form, 'Ana Lima'))->create();

        Livewire::actingAs($form->classroom->teacher)->test(Results::class, ['form' => $form])
            ->call('openQuestion', 2)
            ->assertSeeHtmlInOrder(['O que significa HTML?', 'Ana Lima', 'Linguagem de marcação de hipertexto']);
    }

    public function test_teacher_cannot_open_the_answers_of_someone_outside_the_classroom(): void
    {
        $form = Form::factory()->published()->create();
        $outsider = FormResponse::factory()->create()->user;

        Livewire::actingAs($form->classroom->teacher)->test(Results::class, ['form' => $form])
            ->call('openStudent', $outsider->id)
            ->assertNotFound();
    }

    public function test_student_cannot_open_the_results(): void
    {
        $form = Form::factory()->published()->create();
        $student = $this->enroll($form, 'Ana Lima');

        $this->actingAs($student)->get(route('forms.results', $form))->assertForbidden();
    }

    public function test_teacher_of_another_classroom_gets_404_on_the_results(): void
    {
        $form = Form::factory()->published()->create();
        $otherTeacher = Classroom::factory()->create()->teacher;

        $this->actingAs($otherTeacher)->get(route('forms.results', $form))->assertNotFound();
    }

    private function enroll(Form $form, string $name): User
    {
        return Enrollment::factory()->for($form->classroom)->for(User::factory()->state(['name' => $name]))->create()->user;
    }
}
