<?php

namespace Tests\Feature\Forms;

use App\Enums\FormStatus;
use App\Livewire\Forms\Index;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Form;
use App\Models\FormResponse;
use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class IndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_classroom_page_shows_the_forms_tab_to_the_teacher(): void
    {
        $form = Form::factory()->create(['title' => 'Revisão de HTML']);

        $this->actingAs($form->classroom->teacher)
            ->get(route('classrooms.show', ['classroom' => $form->classroom, 'aba' => 'formularios']))
            ->assertOk()
            ->assertSeeInOrder(['Formulários da turma', 'Criar formulário', 'Revisão de HTML', 'Publicar']);
    }

    public function test_publishing_again_keeps_a_single_post(): void
    {
        $form = Form::factory()->create();

        Livewire::actingAs($form->classroom->teacher)->test(Index::class, ['classroom' => $form->classroom])
            ->call('publish', $form->id)
            ->call('publish', $form->id)
            ->assertHasNoErrors();

        $this->assertSame(FormStatus::Published, $form->refresh()->status);
        $this->assertSame($form->id, Post::sole()->form_id);
    }

    public function test_archived_classroom_blocks_publishing(): void
    {
        $form = Form::factory()->for(Classroom::factory()->archived())->create();

        Livewire::actingAs($form->classroom->teacher)->test(Index::class, ['classroom' => $form->classroom])
            ->call('publish', $form->id)
            ->assertHasErrors(['title'])
            ->assertSee('Reative a turma para publicar.');

        $this->assertSame(FormStatus::Draft, $form->refresh()->status);
        $this->assertDatabaseCount('posts', 0);
    }

    public function test_closing_stops_the_form_and_keeps_the_answers(): void
    {
        $form = FormResponse::factory()->create()->form;

        Livewire::actingAs($form->classroom->teacher)->test(Index::class, ['classroom' => $form->classroom])
            ->call('close', $form->id)
            ->assertHasNoErrors();

        $this->assertSame(FormStatus::Closed, $form->refresh()->status);
        $this->assertDatabaseCount('form_responses', 1);
        $this->assertDatabaseHas('audit_logs', ['action' => 'form.closed', 'classroom_id' => $form->classroom_id]);
    }

    public function test_removing_a_form_removes_its_post_and_answers(): void
    {
        $form = Form::factory()->create();
        $teacher = $form->classroom->teacher;

        Livewire::actingAs($teacher)->test(Index::class, ['classroom' => $form->classroom])
            ->call('publish', $form->id);
        FormResponse::factory()->for($form)->create();

        Livewire::actingAs($teacher)->test(Index::class, ['classroom' => $form->classroom])
            ->call('remove', $form->id)
            ->assertHasNoErrors();

        $this->assertDatabaseCount('forms', 0);
        $this->assertDatabaseCount('posts', 0);
        $this->assertDatabaseCount('form_responses', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'form.removed', 'classroom_id' => $form->classroom_id]);
    }

    public function test_student_cannot_publish_close_or_remove(): void
    {
        $form = Form::factory()->create();
        $student = Enrollment::factory()->for($form->classroom)->create()->user;

        foreach (['publish', 'close', 'remove'] as $action) {
            Livewire::actingAs($student)->test(Index::class, ['classroom' => $form->classroom])
                ->call($action, $form->id)
                ->assertForbidden();
        }

        $this->assertSame(FormStatus::Draft, $form->refresh()->status);
    }

    public function test_teacher_cannot_act_on_a_form_of_another_classroom(): void
    {
        $classroom = Classroom::factory()->create();
        $foreignForm = Form::factory()->create();

        Livewire::actingAs($classroom->teacher)->test(Index::class, ['classroom' => $classroom])
            ->call('remove', $foreignForm->id)
            ->assertNotFound();

        $this->assertModelExists($foreignForm);
    }

    public function test_student_sees_published_forms_and_which_ones_were_answered(): void
    {
        $classroom = Classroom::factory()->create();
        $student = Enrollment::factory()->for($classroom)->create()->user;
        Form::factory()->for($classroom)->create(['title' => 'Rascunho guardado']);
        Form::factory()->for($classroom)->published()->create(['title' => 'Aberto para a turma']);
        $answered = Form::factory()->for($classroom)->published()->create(['title' => 'Feito ontem']);
        FormResponse::factory()->for($answered)->for($student)->create();

        Livewire::actingAs($student)->test(Index::class, ['classroom' => $classroom])
            ->assertDontSee('Rascunho guardado')
            ->assertDontSee('Criar formulário')
            ->assertSeeInOrder(['Respondido', 'Feito ontem', 'Ver minhas respostas', 'Aberto para a turma', 'Responder']);
    }

    public function test_teacher_sees_how_many_enrolled_students_answered(): void
    {
        $form = Form::factory()->published()->create();
        $student = Enrollment::factory()->for($form->classroom)->create()->user;
        Enrollment::factory()->for($form->classroom)->create();
        $formerStudent = Enrollment::factory()->for($form->classroom)->removed()->create()->user;
        FormResponse::factory()->for($form)->for($student)->create();
        FormResponse::factory()->for($form)->for($formerStudent)->create();

        Livewire::actingAs($form->classroom->teacher)->test(Index::class, ['classroom' => $form->classroom])
            ->assertSee('1 de 2 alunos responderam');
    }
}
