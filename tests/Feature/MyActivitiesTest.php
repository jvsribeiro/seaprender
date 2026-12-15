<?php

namespace Tests\Feature;

use App\Enums\PostType;
use App\Livewire\Forms\Respond;
use App\Livewire\MyActivities;
use App\Livewire\Quizzes\Play;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Form;
use App\Models\Post;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Livewire\Livewire;
use Tests\TestCase;

class MyActivitiesTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_opens_what_they_did_and_what_is_missing_in_all_their_classrooms(): void
    {
        $this->travelTo('2026-03-10 09:00:00');
        $student = User::factory()->create();
        $web = $this->enroll($student, 'Programação Web T1');
        $redes = $this->enroll($student, 'Redes T2');
        $waiting = Enrollment::factory()->for($student)->pending()->create()->classroom;
        $archived = Classroom::factory()->archived()->create();
        Enrollment::factory()->for($student)->for($archived)->create();

        $quiz = Quiz::factory()->for($web)->published()->create(['title' => 'Quiz de HTML']);
        QuizAttempt::create(['user_id' => $student->id, 'quiz_id' => $quiz->id, 'score' => 3, 'total' => 4, 'answers' => []]);
        Post::factory()->for($redes)->create(['type' => PostType::Reflection, 'title' => 'Reflexão encerrada', 'closed_at' => now()]);
        $reflection = Post::factory()->for($web)->create(['type' => PostType::Reflection, 'title' => 'Reflexão da semana']);
        $this->travel(1)->hour();
        $form = Form::factory()->for($redes)->published()->create(['title' => 'Formulário de cabos']);
        Quiz::factory()->for($waiting)->published()->create(['title' => 'Quiz da turma em espera']);
        Quiz::factory()->for($archived)->published()->create(['title' => 'Quiz da turma arquivada']);

        Livewire::actingAs($student)->test(MyActivities::class)
            ->assertSeeInOrder(['Atividades feitas', '1 de 4'])
            ->assertViewHas('lists', fn (?array $lists): bool => $lists === null)
            ->call('open')
            ->assertViewHas('lists', fn (array $lists): bool => $lists['total'] === 4
                && $this->titles($lists['pending']) === [['Formulário de cabos', 'Redes T2'], ['Reflexão da semana', 'Programação Web T1']]
                && $this->titles($lists['done']) === [['Quiz de HTML', 'Programação Web T1']]
                && $this->titles($lists['missed']) === [['Reflexão encerrada', 'Redes T2']])
            ->assertSeeHtmlInOrder([
                'Você fez 1 de 4.',
                'O que falta fazer (2)', 'Formulário de cabos', 'Reflexão da semana',
                'Encerradas sem a sua resposta (1)', 'Reflexão encerrada',
                'Já feito (1)', 'Quiz de HTML', 'Programação Web T1', 'Feito em', '10/03/2026', '3 de 4 acertos',
            ])
            ->assertSeeHtml('href="'.route('forms.show', $form->id).'"')
            ->assertSeeHtml('href="'.route('classrooms.show', $web).'#post-'.$reflection->id.'"')
            ->assertDontSee('Quiz da turma em espera')
            ->assertDontSee('Quiz da turma arquivada');
    }

    public function test_student_without_activities_learns_that_the_list_fills_up_later(): void
    {
        $student = User::factory()->create();
        $this->enroll($student, 'Redes T2');

        Livewire::actingAs($student)->test(MyActivities::class)
            ->assertSeeInOrder(['Atividades feitas', '0 de 0'])
            ->call('open')
            ->assertSee('Nenhuma atividade por enquanto')
            ->assertDontSee('O que falta fazer');
    }

    public function test_form_and_quiz_sent_by_the_student_move_the_counter_at_once(): void
    {
        $student = User::factory()->create();
        $classroom = $this->enroll($student, 'Redes T2');
        $form = Form::factory()->for($classroom)->published()->create();
        $quiz = Quiz::factory()->for($classroom)->published()->create();
        $question = QuizQuestion::factory()->for($quiz)->create();
        $counter = Livewire::actingAs($student)->test(MyActivities::class)->assertSeeInOrder(['Atividades feitas', '0 de 2']);

        Livewire::test(Respond::class, ['form' => $form])
            ->set('answers', [1, [], 'Linguagem de marcação', ''])->call('submit')
            ->assertHasNoErrors()->assertDispatched('activities-changed');
        $counter->dispatch('activities-changed')->assertSeeInOrder(['Atividades feitas', '1 de 2']);

        Livewire::test(Play::class, ['quiz' => $quiz])
            ->set("answers.{$question->id}", 0)->call('submit')
            ->assertHasNoErrors()->assertDispatched('activities-changed');
        $counter->dispatch('activities-changed')->assertSeeInOrder(['Atividades feitas', '2 de 2']);
    }

    private function enroll(User $student, string $classroom): Classroom
    {
        return Enrollment::factory()->for($student)->for(Classroom::factory()->state(['name' => $classroom]))->create()->classroom;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $activities
     * @return list<array{0: string, 1: string}>
     */
    private function titles(Collection $activities): array
    {
        return $activities->map(fn (array $activity): array => [$activity['title'], $activity['classroom']])->all();
    }
}
