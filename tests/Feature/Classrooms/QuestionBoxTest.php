<?php

namespace Tests\Feature\Classrooms;

use App\Enums\ClassroomStatus;
use App\Enums\PostType;
use App\Livewire\Classrooms\Feed;
use App\Livewire\Classrooms\QuestionBox;
use App\Livewire\Classrooms\Tools;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Post;
use App\Models\PostQuestion;
use App\Models\User;
use App\Support\ClassroomProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class QuestionBoxTest extends TestCase
{
    use RefreshDatabase;

    public function test_classmates_read_the_question_without_the_name_of_who_asked(): void
    {
        $classroom = Classroom::factory()->create();
        $ana = $this->enroll($classroom, 'Ana Lima');
        $bia = $this->enroll($classroom, 'Bia Souza');

        Livewire::actingAs($classroom->teacher)->test(Tools::class, ['classroom' => $classroom])
            ->call('publishQuestionBox')->assertHasErrors(['boxTitle' => 'required'])
            ->set('boxTitle', 'Dúvidas de HTML')->set('boxInstructions', 'Pergunte o que quiser.')
            ->call('publishQuestionBox')->assertHasNoErrors();
        $post = $classroom->posts()->where('type', PostType::QuestionBox)->sole();

        Livewire::actingAs($ana)->test(QuestionBox::class, ['post' => $post])
            ->call('ask')->assertSee('Escreva a sua dúvida.')
            ->set('question', 'Para que serve o href?')->call('ask')->assertHasNoErrors()
            ->assertSet('question', '')->assertSee('Para que serve o href?')->assertSee('Sua dúvida');

        Livewire::actingAs($bia)->test(Feed::class, ['classroom' => $classroom])
            ->assertSeeInOrder(['Caixa de dúvidas', 'Dúvidas de HTML', 'Para que serve o href?'])
            ->assertDontSee('Ana Lima')->assertDontSee('Conta como atividade');
        Livewire::actingAs($bia)->test(QuestionBox::class, ['post' => $post])
            ->set('showNames', true)->assertDontSee('Ana Lima')->assertDontSee('Sua dúvida');

        Livewire::actingAs($classroom->teacher)->test(QuestionBox::class, ['post' => $post])
            ->assertSee('Para que serve o href?')->assertDontSee('Ana Lima')
            ->set('showNames', true)->assertSee('Perguntado por Ana Lima');
    }

    public function test_most_voted_question_comes_first_and_a_second_click_takes_the_vote_back(): void
    {
        $classroom = Classroom::factory()->create();
        $ana = $this->enroll($classroom, 'Ana Lima');
        $bia = $this->enroll($classroom, 'Bia Souza');
        $post = $this->box($classroom);
        $first = PostQuestion::factory()->for($post)->for($ana)->create(['body' => 'Como centralizo um texto?']);
        $second = PostQuestion::factory()->for($post)->for($ana)->create(['body' => 'O que é uma tag?']);

        Livewire::actingAs($bia)->test(QuestionBox::class, ['post' => $post])
            ->assertSeeInOrder([$first->body, $second->body])
            ->call('toggleVote', $second->id)->assertSeeHtmlInOrder([$second->body, $first->body])
            ->call('toggleVote', $second->id)->assertSeeHtmlInOrder([$first->body, $second->body]);

        Livewire::actingAs($ana)->test(QuestionBox::class, ['post' => $post])->call('toggleVote', $first->id);
        $this->assertDatabaseEmpty('post_question_votes');
    }

    public function test_teacher_answers_and_the_students_with_that_question_are_told(): void
    {
        $classroom = Classroom::factory()->create();
        $ana = $this->enroll($classroom, 'Ana Lima');
        $bia = $this->enroll($classroom, 'Bia Souza');
        $caio = $this->enroll($classroom, 'Caio Reis');
        $post = $this->box($classroom, ['title' => 'Dúvidas de HTML']);
        $question = PostQuestion::factory()->for($post)->for($ana)->create(['body' => 'Para que serve o href?']);
        $question->voters()->attach($bia);

        Livewire::actingAs($classroom->teacher)->test(QuestionBox::class, ['post' => $post])
            ->call('startAnswer', $question->id)->assertSee('Marcar como respondida')
            ->set('answer', 'Ele guarda o destino do link.')->call('saveAnswer')->assertHasNoErrors()
            ->assertSet('answeringId', null)->assertSee('Nenhuma dúvida esperando resposta.')
            ->assertSee('Ver 1 dúvida respondida');

        Livewire::actingAs($caio)->test(QuestionBox::class, ['post' => $post])
            ->set('showAnswered', true)
            ->assertSeeHtmlInOrder(['Para que serve o href?', 'Resposta:', 'Ele guarda o destino do link.'])
            ->assertDontSee('Ana Lima');

        foreach ([$ana, $bia] as $student) {
            $this->assertSame(['Sua dúvida foi respondida', 'Dúvidas de HTML'], [$student->notifications()->sole()->data['title'], $student->notifications()->sole()->data['body']]);
        }
        $this->assertSame(0, $caio->notifications()->count());

        Livewire::actingAs($classroom->teacher)->test(QuestionBox::class, ['post' => $post])
            ->call('reopen', $question->id)->assertSee('1 dúvida esperando resposta')
            ->call('startAnswer', $question->id)->assertSet('answer', 'Ele guarda o destino do link.')
            ->set('answer', '')->call('saveAnswer')
            ->set('showAnswered', true)->assertSee('Respondida em aula.');
    }

    public function test_student_takes_back_only_an_own_question_that_has_no_answer(): void
    {
        $classroom = Classroom::factory()->create();
        $ana = $this->enroll($classroom, 'Ana Lima');
        $post = $this->box($classroom);
        $own = PostQuestion::factory()->for($post)->for($ana)->create();
        $answered = PostQuestion::factory()->for($post)->for($ana)->answered()->create();
        $other = PostQuestion::factory()->for($post)->for($this->enroll($classroom, 'Bia Souza'))->create();
        $elsewhere = PostQuestion::factory()->for($ana)->create();

        Livewire::actingAs($ana)->test(QuestionBox::class, ['post' => $post])
            ->call('remove', $own->id)->call('remove', $answered->id)->call('remove', $elsewhere->id)
            ->call('remove', $other->id)->assertForbidden();
        $this->assertModelMissing($own);
        $this->assertSame([$answered->id, $other->id, $elsewhere->id], PostQuestion::query()->orderBy('id')->pluck('id')->all());

        Livewire::actingAs($classroom->teacher)->test(QuestionBox::class, ['post' => $post])->call('remove', $other->id);
        $this->assertModelMissing($other);
        $this->assertDatabaseHas('audit_logs', ['action' => 'post.question_removed', 'actor_id' => $classroom->teacher_id]);
    }

    public function test_student_with_five_questions_waiting_is_asked_to_wait_for_an_answer(): void
    {
        $classroom = Classroom::factory()->create();
        $ana = $this->enroll($classroom, 'Ana Lima');
        $post = $this->box($classroom);
        PostQuestion::factory()->for($post)->for($ana)->answered()->create();
        $waiting = PostQuestion::factory()->count(5)->for($post)->for($ana)->create();

        $box = Livewire::actingAs($ana)->test(QuestionBox::class, ['post' => $post])
            ->set('question', 'Mais uma?')->call('ask')->assertSee('Você já tem 5 dúvidas esperando resposta.');
        $this->assertDatabaseMissing('post_questions', ['body' => 'Mais uma?']);

        $box->call('remove', $waiting->first()->id)->call('ask')->assertHasNoErrors();
        $this->assertDatabaseHas('post_questions', ['body' => 'Mais uma?', 'user_id' => $ana->id]);
    }

    public function test_closed_box_takes_no_question_and_the_teacher_still_answers_the_ones_it_has(): void
    {
        $classroom = Classroom::factory()->create();
        $ana = $this->enroll($classroom, 'Ana Lima');
        $bia = $this->enroll($classroom, 'Bia Souza');
        $post = $this->box($classroom);
        $question = PostQuestion::factory()->for($post)->for($ana)->create();
        $teacher = Livewire::actingAs($classroom->teacher)->test(QuestionBox::class, ['post' => $post])->call('close')->assertSee('Encerrada');

        Livewire::actingAs($bia)->test(QuestionBox::class, ['post' => $post])
            ->assertDontSee('Enviar dúvida')
            ->set('question', 'Ainda dá tempo?')->call('ask')->assertSee('Esta participação está encerrada.')
            ->call('toggleVote', $question->id)->assertSee('Esta participação está encerrada.');
        $this->assertDatabaseCount('post_questions', 1);
        $this->assertDatabaseEmpty('post_question_votes');

        Livewire::actingAs($classroom->teacher);
        $teacher->call('startAnswer', $question->id)->call('saveAnswer')->assertSee('Ver 1 dúvida respondida');

        $classroom->forceFill(['status' => ClassroomStatus::Archived])->save();
        $teacher->call('reopen', $question->id)->assertSee('Reative a turma para responder às dúvidas.');
        $this->assertNotNull($question->refresh()->answered_at);
    }

    public function test_only_the_teacher_answers_and_only_students_ask(): void
    {
        $classroom = Classroom::factory()->create();
        $ana = $this->enroll($classroom, 'Ana Lima');
        $post = $this->box($classroom);
        $question = PostQuestion::factory()->for($post)->for($ana)->create();

        foreach (['startAnswer', 'reopen'] as $action) {
            Livewire::actingAs($ana)->test(QuestionBox::class, ['post' => $post])->call($action, $question->id)->assertForbidden();
        }
        Livewire::actingAs($ana)->test(QuestionBox::class, ['post' => $post])->call('saveAnswer')->assertForbidden();
        Livewire::actingAs($classroom->teacher)->test(QuestionBox::class, ['post' => $post])->set('question', 'Eu?')->call('ask')->assertForbidden();
        Livewire::actingAs(User::factory()->create())->test(QuestionBox::class, ['post' => $post])->assertNotFound();

        $this->assertSame(['completed' => 0, 'total' => 0], ClassroomProgress::forStudent($ana));
    }

    private function enroll(Classroom $classroom, string $name): User
    {
        return Enrollment::factory()->for($classroom)->for(User::factory()->create(['name' => $name]))->create()->user;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function box(Classroom $classroom, array $attributes = []): Post
    {
        return Post::factory()->for($classroom)->create(['type' => PostType::QuestionBox, ...$attributes]);
    }
}
