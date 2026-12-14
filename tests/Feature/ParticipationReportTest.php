<?php

namespace Tests\Feature;

use App\Actions\Classrooms\ManageRewards;
use App\Livewire\Admin\Participation;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Form;
use App\Models\FormResponse;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class ParticipationReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_the_admin_opens_the_participation_report(): void
    {
        $this->actingAs(User::factory()->teacher()->create())->get(route('admin.participation'))->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('admin.participation'))->assertForbidden();

        $this->actingAs(User::factory()->admin()->create())->get(route('admin.participation'))
            ->assertOk()
            ->assertSee('Quem participa mais e quem participa menos')
            ->assertSee('Ainda não há o que comparar');
    }

    public function test_report_lists_who_takes_part_the_most_and_the_least(): void
    {
        $classroom = Classroom::factory()->create(['name' => 'Programação Web T1']);
        $forms = Form::factory()->published()->count(2)->create(['classroom_id' => $classroom->id]);
        $ana = $this->student($classroom, 'Ana Souza');
        $bruno = $this->student($classroom, 'Bruno Lima');
        $this->student($classroom, 'Carla Dias');
        $this->answer($ana, $forms[0]);
        $this->answer($ana, $forms[1]);
        $this->answer($bruno, $forms[0]);

        Livewire::actingAs(User::factory()->admin()->create())->test(Participation::class)
            ->assertViewHas('most', fn (Collection $rows): bool => $rows->pluck('student.name')->all() === ['Ana Souza', 'Bruno Lima'])
            ->assertViewHas('least', fn (Collection $rows): bool => $rows->pluck('student.name')->all() === ['Carla Dias'])
            ->assertViewHas('averageRate', 50)
            ->assertViewHas('idleCount', 1)
            ->assertSeeInOrder(['Participam mais', 'Ana Souza', '100%', 'Bruno Lima', '50%', 'Participam menos', 'Carla Dias', '0%']);
    }

    public function test_a_tie_goes_to_who_did_more_and_then_to_who_earned_more_senacoins(): void
    {
        $small = Classroom::factory()->create();
        $smallForm = Form::factory()->published()->create(['classroom_id' => $small->id]);
        $big = Classroom::factory()->create();
        $bigForms = Form::factory()->published()->count(2)->create(['classroom_id' => $big->id]);

        $davi = $this->student($small, 'Davi');
        $eva = $this->student($small, 'Eva');
        $fabio = $this->student($big, 'Fábio');
        $this->answer($davi, $smallForm);
        $this->answer($eva, $smallForm);
        $this->answer($fabio, $bigForms[0]);
        $this->answer($fabio, $bigForms[1]);
        app(ManageRewards::class)->award($small->teacher, $small, $eva->id, 20, 'Ajudou a turma', (string) Str::uuid());

        Livewire::actingAs(User::factory()->admin()->create())->test(Participation::class)
            ->assertViewHas('most', fn (Collection $rows): bool => $rows->pluck('student.name')->all() === ['Fábio', 'Eva'])
            ->assertViewHas('least', fn (Collection $rows): bool => $rows->pluck('student.name')->all() === ['Davi'])
            ->assertSee('20 SenaCoins');
    }

    public function test_report_filters_by_classroom_and_by_the_area_of_the_teacher(): void
    {
        $web = Classroom::factory()->create([
            'name' => 'Programação Web T1',
            'teacher_id' => User::factory()->teacher()->create(['teaching_area' => 'Informática'])->id,
        ]);
        Classroom::factory()->create([
            'name' => 'Redes de Computadores T2',
            'teacher_id' => User::factory()->teacher()->create(['teaching_area' => 'Redes'])->id,
        ]);
        $classrooms = fn (array $names) => fn (Collection $summaries): bool => $summaries->pluck('classroom.name')->all() === $names;

        Livewire::actingAs(User::factory()->admin()->create())->test(Participation::class)
            ->assertViewHas('areas', fn (Collection $areas): bool => $areas->all() === ['Informática', 'Redes'])
            ->assertViewHas('summaries', $classrooms(['Programação Web T1', 'Redes de Computadores T2']))
            ->set('area', 'Redes')
            ->assertViewHas('summaries', $classrooms(['Redes de Computadores T2']))
            ->set('area', '')
            ->set('classroomId', (string) $web->id)
            ->assertViewHas('summaries', $classrooms(['Programação Web T1']))
            ->assertSee('Informática');
    }

    public function test_closed_classrooms_stay_out_and_classrooms_without_activities_rank_nobody(): void
    {
        $this->student(Classroom::factory()->create(['name' => 'Turma sem atividades']), 'Gabi');
        $closed = Classroom::factory()->archived()->create(['name' => 'Turma encerrada']);
        $this->answer($this->student($closed, 'Heitor'), Form::factory()->published()->create(['classroom_id' => $closed->id]));

        Livewire::actingAs(User::factory()->admin()->create())->test(Participation::class)
            ->assertViewHas('most', fn (Collection $rows): bool => $rows->isEmpty())
            ->assertViewHas('summaries', fn (Collection $summaries): bool => $summaries->pluck('classroom.name')->all() === ['Turma sem atividades']
                && $summaries->sole()['rate'] === null)
            ->assertSee('Ainda não há o que comparar')
            ->assertDontSee('Turma encerrada')
            ->assertDontSee('Heitor');
    }

    public function test_students_away_for_a_week_or_who_never_came_are_counted(): void
    {
        $classroom = Classroom::factory()->create();
        $this->student($classroom, 'Iara')->forceFill(['last_seen_at' => now()->subDays(8)])->save();
        $this->student($classroom, 'Joana')->forceFill(['last_seen_at' => null])->save();
        $this->student($classroom, 'Kauê')->forceFill(['last_seen_at' => now()->subDay()])->save();

        Livewire::actingAs(User::factory()->admin()->create())->test(Participation::class)
            ->assertViewHas('awayCount', 2)
            ->assertViewHas('summaries', fn (Collection $summaries): bool => $summaries->sole()['students'] === 3 && $summaries->sole()['away'] === 2);
    }

    private function student(Classroom $classroom, string $name): User
    {
        $student = User::factory()->create(['name' => $name]);
        Enrollment::factory()->for($classroom)->for($student)->create();

        return $student;
    }

    private function answer(User $student, Form $form): void
    {
        FormResponse::factory()->create(['form_id' => $form->id, 'user_id' => $student->id]);
    }
}
