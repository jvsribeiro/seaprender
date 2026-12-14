<?php

namespace Tests\Feature\Classrooms;

use App\Actions\Forms\PublishForm;
use App\Livewire\Classrooms\Feed;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Form;
use App\Models\FormResponse;
use App\Support\ClassroomProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FormsOnTheClassroomTest extends TestCase
{
    use RefreshDatabase;

    public function test_published_form_is_announced_on_the_mural_and_counts_toward_progress(): void
    {
        $classroom = Classroom::factory()->create();
        $student = Enrollment::factory()->for($classroom)->create()->user;
        $form = Form::factory()->for($classroom)->create();
        Form::factory()->for($classroom)->create();

        $this->assertSame(['completed' => 0, 'total' => 0], ClassroomProgress::forStudent($student));

        app(PublishForm::class)->handle($classroom->teacher, $form);

        Livewire::actingAs($student)->test(Feed::class, ['classroom' => $classroom])
            ->assertSee('Responder formulário')
            ->assertSeeHtml('href="'.route('forms.show', $form).'"');
        $this->assertSame(['completed' => 0, 'total' => 1], ClassroomProgress::forStudent($student));

        FormResponse::factory()->for($form)->for($student)->create();

        $this->assertSame(['completed' => 1, 'total' => 1], ClassroomProgress::forStudent($student));
        Livewire::actingAs($student)->test(Feed::class, ['classroom' => $classroom])
            ->assertSee('Ver minhas respostas')
            ->assertDontSee('Responder formulário');
        $this->assertSame(1, ClassroomProgress::totals($classroom)['form']);
    }

    public function test_form_post_leaves_the_mural_only_through_the_form_itself(): void
    {
        $classroom = Classroom::factory()->create();
        $form = Form::factory()->for($classroom)->create();
        app(PublishForm::class)->handle($classroom->teacher, $form);
        $post = $classroom->posts()->sole();

        Livewire::actingAs($classroom->teacher)->test(Feed::class, ['classroom' => $classroom])
            ->assertSee('Gerenciar formulário')
            ->call('removePost', $post->id);

        $this->assertModelExists($post);
        $this->assertTrue($form->refresh()->isPublished());
    }
}
