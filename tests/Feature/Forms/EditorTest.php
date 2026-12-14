<?php

namespace Tests\Feature\Forms;

use App\Actions\Forms\SaveForm;
use App\Enums\FormStatus;
use App\Enums\PointTiming;
use App\Enums\PostType;
use App\Livewire\Forms\Editor;
use App\Livewire\Forms\Index;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Form;
use App\Models\FormResponse;
use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class EditorTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_creates_and_publishes_a_form_on_the_feed(): void
    {
        $classroom = Classroom::factory()->create();

        $this->fillEditor($classroom)->call('saveAndPublish')->assertHasNoErrors();

        $form = Form::sole();
        $post = Post::sole();

        $this->assertSame(FormStatus::Published, $form->status);
        $this->assertSame('Revisão de HTML', $form->title);
        $this->assertEquals([
            ['type' => 'choice', 'prompt' => 'Qual tag cria um link?', 'required' => true, 'options' => ['<a>', '<link>']],
            ['type' => 'essay', 'prompt' => 'Conte o que você aprendeu.', 'required' => false, 'options' => []],
        ], $form->questions);
        $this->assertSame(PostType::Form, $post->type);
        $this->assertSame($form->id, $post->form_id);
        $this->assertSame('Revisão de HTML', $post->title);
        $this->assertDatabaseHas('audit_logs', ['action' => 'form.published', 'classroom_id' => $classroom->id]);
    }

    public function test_draft_stays_out_of_the_feed_and_hidden_from_students(): void
    {
        $classroom = Classroom::factory()->create();
        $student = Enrollment::factory()->for($classroom)->create()->user;

        $this->fillEditor($classroom)->call('save')->assertHasNoErrors();

        $form = Form::sole();

        $this->assertSame(FormStatus::Draft, $form->status);
        $this->assertDatabaseCount('posts', 0);
        $this->actingAs($student)->get(route('forms.show', $form))->assertNotFound();

        Livewire::actingAs($student)->test(Index::class, ['classroom' => $classroom])
            ->assertDontSee('Revisão de HTML');
    }

    public function test_teacher_opens_the_editor_of_a_new_and_of_an_existing_form(): void
    {
        $form = Form::factory()->create(['title' => 'Revisão de HTML']);
        $teacher = $form->classroom->teacher;

        $this->actingAs($teacher)->get(route('forms.create', $form->classroom))
            ->assertOk()
            ->assertSee('Novo formulário');
        $this->actingAs($teacher)->get(route('forms.edit', $form))
            ->assertOk()
            ->assertSeeInOrder(['Editar formulário', 'Pergunta 4', 'Salvar rascunho']);
    }

    public function test_question_needs_a_prompt_and_filled_options(): void
    {
        $classroom = Classroom::factory()->create();

        $this->fillEditor($classroom)
            ->set('questions', [['type' => 'choice', 'prompt' => '', 'required' => true, 'options' => ['Só uma', '']]])
            ->call('save')
            ->assertHasErrors(['questions.0.prompt', 'questions.0.options.1']);

        $this->assertDatabaseCount('forms', 0);
    }

    public function test_choice_question_with_a_single_option_is_rejected(): void
    {
        $classroom = Classroom::factory()->create();

        $this->fillEditor($classroom)
            ->set('questions', [['type' => 'multiple', 'prompt' => 'Marque as certas', 'required' => true, 'options' => ['Só uma']]])
            ->call('save')
            ->assertHasErrors(['questions.0.options']);

        $this->assertDatabaseCount('forms', 0);
    }

    public function test_teacher_moves_a_question_up(): void
    {
        $classroom = Classroom::factory()->create();

        $this->fillEditor($classroom)
            ->call('moveQuestion', 1, -1)
            ->assertSet('questions.0.prompt', 'Conte o que você aprendeu.')
            ->assertSet('questions.1.prompt', 'Qual tag cria um link?');
    }

    public function test_switching_a_text_question_to_choice_opens_two_blank_options(): void
    {
        $classroom = Classroom::factory()->create();

        $this->fillEditor($classroom)
            ->set('questions.1.type', 'multiple')
            ->assertSet('questions.1.options', ['', '']);
    }

    public function test_editor_keeps_the_questions_after_the_first_answer_and_still_renames_the_form(): void
    {
        $form = FormResponse::factory()->create()->form;
        $questions = $form->questions;

        Livewire::actingAs($form->classroom->teacher)->test(Editor::class, ['form' => $form])
            ->set('title', 'Título novo')
            ->set('questions', [['type' => 'short', 'prompt' => 'Outra pergunta', 'required' => true, 'options' => []]])
            ->call('save')
            ->assertHasNoErrors();

        $form->refresh();

        $this->assertSame('Título novo', $form->title);
        $this->assertSame($questions, $form->questions);
    }

    public function test_changing_the_questions_of_an_answered_form_is_rejected(): void
    {
        $form = FormResponse::factory()->create()->form;

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Este formulário já tem respostas. Só o título e a descrição podem mudar.');

        app(SaveForm::class)->handle(
            $form->classroom->teacher,
            $form->classroom,
            $form,
            ['title' => $form->title, 'description' => null],
            [['type' => 'short', 'prompt' => 'Outra pergunta', 'required' => true, 'options' => []]],
        );
    }

    public function test_renaming_a_published_form_renames_its_post(): void
    {
        $classroom = Classroom::factory()->create();

        $this->fillEditor($classroom)->call('saveAndPublish');

        Livewire::actingAs($classroom->teacher)->test(Editor::class, ['form' => Form::sole()])
            ->set('title', 'Revisão de CSS')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Revisão de CSS', Post::sole()->title);
    }

    public function test_archived_classroom_blocks_saving(): void
    {
        $classroom = Classroom::factory()->archived()->create();

        $this->fillEditor($classroom)
            ->call('save')
            ->assertHasErrors(['title'])
            ->assertSee('Reative a turma para salvar formulários.');

        $this->assertDatabaseCount('forms', 0);
    }

    public function test_teacher_sets_how_much_the_form_is_worth_and_when_it_pays(): void
    {
        $classroom = Classroom::factory()->create();

        $this->fillEditor($classroom)->assertSet('points', '10')
            ->set('points', '-1')->call('save')->assertHasErrors(['points' => 'between'])
            ->set('points', '15')->set('pointsTiming', 'later')->call('save')->assertHasNoErrors();

        $form = Form::sole();
        $this->assertSame(15, $form->points);
        $this->assertSame(PointTiming::Later, $form->points_timing);
    }

    public function test_teacher_allows_pasting_in_the_text_answers(): void
    {
        $classroom = Classroom::factory()->create();

        $this->fillEditor($classroom)
            ->assertSet('allowPaste', false)
            ->assertSee('Copiar, colar e arrastar texto ficam bloqueados neste campo.')
            ->set('allowPaste', true)
            ->assertSee('Copiar e colar estão liberados neste formulário.')
            ->call('saveAndPublish')
            ->assertHasNoErrors();

        $this->assertTrue(Form::sole()->allow_paste);
    }

    public function test_teacher_blocks_pasting_again_on_a_form_that_already_has_answers(): void
    {
        $form = FormResponse::factory()->for(Form::factory()->published()->allowingPaste())->create()->form;

        Livewire::actingAs($form->classroom->teacher)->test(Editor::class, ['form' => $form])
            ->assertSet('allowPaste', true)
            ->set('allowPaste', false)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertFalse($form->refresh()->allow_paste);
    }

    public function test_student_cannot_open_the_editor(): void
    {
        $form = Form::factory()->published()->create();
        $student = Enrollment::factory()->for($form->classroom)->create()->user;

        $this->actingAs($student)->get(route('forms.create', $form->classroom))->assertForbidden();
        $this->actingAs($student)->get(route('forms.edit', $form))->assertForbidden();
    }

    public function test_teacher_of_another_classroom_gets_404_on_the_editor(): void
    {
        $form = Form::factory()->create();
        $otherTeacher = Classroom::factory()->create()->teacher;

        $this->actingAs($otherTeacher)->get(route('forms.edit', $form))->assertNotFound();
    }

    private function fillEditor(Classroom $classroom): Testable
    {
        return Livewire::actingAs($classroom->teacher)->test(Editor::class, ['classroom' => $classroom])
            ->set('title', 'Revisão de HTML')
            ->set('questions', [
                ['type' => 'choice', 'prompt' => 'Qual tag cria um link?', 'required' => true, 'options' => ['<a>', '<link>']],
                ['type' => 'essay', 'prompt' => 'Conte o que você aprendeu.', 'required' => false, 'options' => []],
            ]);
    }
}
