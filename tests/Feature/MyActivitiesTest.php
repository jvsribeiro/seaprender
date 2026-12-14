<?php

namespace Tests\Feature;

use App\Enums\PostType;
use App\Livewire\MyActivities;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Form;
use App\Models\Post;
use App\Models\Quiz;
use App\Models\QuizAttempt;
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
