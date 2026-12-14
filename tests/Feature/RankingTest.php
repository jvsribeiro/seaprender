<?php

namespace Tests\Feature;

use App\Actions\Classrooms\ManageRewards;
use App\Actions\Classrooms\SetClassroomRanking;
use App\Livewire\Ranking;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\User;
use App\Support\ClassroomRanking;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class RankingTest extends TestCase
{
    use RefreshDatabase;

    public function test_class_sees_the_dev_ranking_only_after_the_teacher_turns_it_on(): void
    {
        $classroom = Classroom::factory()->create();
        $ana = $this->enroll($classroom, 'Ana Lima');
        $bruno = $this->enroll($classroom, 'Bruno Souza');
        $carla = $this->enroll($classroom, 'Carla Dias');
        $this->give($classroom, $ana, 30);
        $this->give($classroom, $bruno, 50);
        $this->give($classroom, $carla, 30);

        $this->actingAs($ana)->get(route('dashboard'))->assertOk()->assertDontSeeHtml('href="'.route('ranking').'"');
        $this->actingAs($ana)->get(route('ranking'))->assertOk()->assertSee('Nenhum ranking ligado')->assertDontSee('Bruno S.');

        Livewire::actingAs($classroom->teacher)->test(Ranking::class)
            ->assertSee('Desligado: só você vê.')
            ->assertSeeInOrder(['Bruno Souza', 'Ana Lima', 'Carla Dias'])
            ->call('toggleRanking')
            ->assertDispatched('toast', message: 'Ranking ligado. A turma já vê a classificação.');

        $this->assertTrue($classroom->refresh()->ranking_enabled);
        $this->assertDatabaseHas('audit_logs', ['action' => 'classroom.ranking_on', 'classroom_id' => $classroom->id]);

        $this->spend($classroom, $bruno, 40);

        $this->actingAs($ana)->get(route('dashboard'))->assertSeeInOrder(['Ranking'])->assertSeeHtml('href="'.route('ranking').'"');
        $this->actingAs($ana)->get(route('ranking'))->assertOk()
            ->assertSeeInOrder(['1º', 'Bruno S.', '50 SenaCoins', '2º', 'Você', '30 SenaCoins', '2º', 'Carla D.', '30 SenaCoins'])
            ->assertDontSee('Bruno Souza');
    }

    public function test_only_the_teacher_of_the_class_turns_the_ranking_on_or_off(): void
    {
        $classroom = Classroom::factory()->create(['name' => 'Turma de Web', 'ranking_enabled' => true]);
        $student = $this->enroll($classroom, 'Ana Lima');
        $otherTeacher = Classroom::factory()->create()->teacher;

        Livewire::actingAs($student)->test(Ranking::class)->call('toggleRanking')->assertForbidden();
        Livewire::actingAs($otherTeacher)->test(Ranking::class)->assertDontSee('Turma de Web');
        $this->assertThrows(
            fn () => app(SetClassroomRanking::class)->handle($otherTeacher, $classroom, false),
            AuthorizationException::class,
        );

        $this->assertTrue($classroom->refresh()->ranking_enabled);
    }

    public function test_student_outside_the_top_places_still_sees_their_own_place(): void
    {
        $classroom = Classroom::factory()->create(['ranking_enabled' => true]);
        foreach (range(1, ClassroomRanking::TOP) as $place) {
            $this->give($classroom, $this->enroll($classroom, "Aluno {$place} Silva"), 100 - $place);
        }
        $last = $this->enroll($classroom, 'Zeca Moura');

        Livewire::actingAs($last)->test(Ranking::class)
            ->assertSeeInOrder([ClassroomRanking::TOP.'º', (ClassroomRanking::TOP + 1).'º', 'Sua posição', '0 SenaCoins'])
            ->assertDontSee('Você');
        Livewire::actingAs($classroom->teacher)->test(Ranking::class)->assertSee('Zeca Moura');
    }

    private function enroll(Classroom $classroom, string $name): User
    {
        return Enrollment::factory()->for($classroom)->for(User::factory()->state(['name' => $name]))->create()->user;
    }

    private function give(Classroom $classroom, User $student, int $amount): void
    {
        app(ManageRewards::class)->award($classroom->teacher, $classroom, $student->id, $amount, 'Participou', (string) Str::uuid());
    }

    private function spend(Classroom $classroom, User $student, int $cost): void
    {
        $rewards = app(ManageRewards::class);
        $rewards->create($classroom->teacher, $classroom, ['title' => 'Adesivo', 'cost' => $cost, 'stock' => 1]);
        $rewards->setShopOpen($classroom->teacher, $classroom, true);
        $rewards->redeem($student, $classroom, DB::table('classroom_rewards')->where('classroom_id', $classroom->id)->value('id'), (string) Str::uuid());
    }
}
