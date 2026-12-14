<?php

namespace Tests\Feature;

use App\Actions\Classrooms\ManageRewards;
use App\Livewire\Account\Points;
use App\Livewire\Hud;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\User;
use App\Notifications\ClassroomNotice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class HudTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_sees_points_of_running_classes_and_reads_the_bell(): void
    {
        $classroom = Classroom::factory()->create(['name' => 'Turma do HTML']);
        $closed = Classroom::factory()->archived()->create(['name' => 'Turma antiga']);
        $student = Enrollment::factory()->for($classroom)->create()->user;
        Enrollment::factory()->for($closed)->for($student)->create();
        $this->givePoints($classroom, $student, 30, -10);
        $this->givePoints($closed, $student, 50);
        $student->notify(ClassroomNotice::pointsEarned($classroom, 30, 'Quiz · HTML'));

        Livewire::actingAs($student)->test(Hud::class)
            ->assertSeeHtml('data-total="20"')
            ->assertSee('Turma do HTML')
            ->assertDontSee('Turma antiga')
            ->assertSee('Avisos: 1 novo')
            ->assertSee('Quiz · HTML')
            ->call('markAllRead')
            ->assertDontSee('Avisos: 1 novo');

        $this->assertSame(0, $student->unreadNotifications()->count());
    }

    public function test_points_given_by_the_teacher_show_up_by_themselves_once(): void
    {
        $classroom = Classroom::factory()->create();
        $student = Enrollment::factory()->for($classroom)->create()->user;
        $student->notify(ClassroomNotice::pointsEarned($classroom, 3, 'Notícia antiga'));

        $hud = Livewire::actingAs($student)->test(Hud::class)
            ->call('checkNotices')->assertNotDispatched('toast');

        $this->travel(1)->minute();
        app(ManageRewards::class)->award($classroom->teacher, $classroom, $student->id, 5, 'Participou da aula', (string) Str::uuid());

        $hud->call('checkNotices')
            ->assertDispatched('toast', message: '+5 SenaCoins · Participou da aula')
            ->assertDispatched('points-arrived')
            ->assertSeeHtml('data-total="5"')
            ->assertSee('Avisos: 2 novos')
            ->call('checkNotices')->assertNotDispatched('toast');

        $this->travel(1)->minute();
        $student->notify(ClassroomNotice::pointsEarned($classroom, 2, 'Curtiu e comentou'));
        $hud->dispatch('points-earned')->call('checkNotices')->assertNotDispatched('toast');
    }

    public function test_opening_a_notice_marks_it_read_and_opens_its_page(): void
    {
        $classroom = Classroom::factory()->create();
        $student = Enrollment::factory()->for($classroom)->create()->user;
        $student->notify(ClassroomNotice::pointsEarned($classroom, 5, 'Mural'));
        $classroom->teacher->notify(ClassroomNotice::rewardRedeemed($classroom, $student->name, 'Adesivo'));
        $notice = $student->notifications()->sole();

        Livewire::actingAs($student)->test(Hud::class)
            ->call('openNotice', $notice->id)
            ->assertRedirect(route('classrooms.show', [$classroom, 'aba' => 'loja']));

        $this->assertNotNull($notice->fresh()->read_at);

        Livewire::actingAs($student)->test(Hud::class)
            ->call('openNotice', $classroom->teacher->notifications()->sole()->id)
            ->assertNotFound();
    }

    public function test_teacher_has_the_bell_but_no_points(): void
    {
        $classroom = Classroom::factory()->create();

        Livewire::actingAs($classroom->teacher)->test(Hud::class)
            ->assertSee('Avisos')
            ->assertSee('Pedidos de resgate da lojinha aparecem aqui.')
            ->assertDontSeeHtml('hud-chip');
    }

    public function test_student_page_lists_each_class_with_its_history(): void
    {
        $classroom = Classroom::factory()->create(['name' => 'Turma do CSS']);
        $student = Enrollment::factory()->for($classroom)->create()->user;
        $classmate = Enrollment::factory()->for($classroom)->create()->user;
        $this->givePoints($classroom, $student, 12);
        $this->givePoints($classroom, $classmate, 99);

        $this->actingAs($student)->get(route('account.points'))->assertOk()
            ->assertSee('Meus SenaCoins')
            ->assertSee('Turma do CSS')
            ->assertSee('Ponto de teste 12')
            ->assertDontSee('Ponto de teste 99');

        Livewire::actingAs($student)->test(Points::class)->assertSeeHtml(route('classrooms.show', [$classroom, 'aba' => 'loja']));

        $this->actingAs($classroom->teacher)->get(route('account.points'))->assertForbidden();
    }

    private function givePoints(Classroom $classroom, User $student, int ...$amounts): void
    {
        foreach ($amounts as $amount) {
            DB::table('classroom_point_entries')->insert([
                'classroom_id' => $classroom->id,
                'user_id' => $student->id,
                'actor_id' => $classroom->teacher_id,
                'amount' => $amount,
                'reason' => "Ponto de teste {$amount}",
                'created_at' => now(),
            ]);
        }
    }
}
