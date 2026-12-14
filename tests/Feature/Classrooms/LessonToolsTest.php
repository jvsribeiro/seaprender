<?php

namespace Tests\Feature\Classrooms;

use App\Enums\ClassroomStatus;
use App\Enums\PostType;
use App\Livewire\Classrooms\Tools;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LessonToolsTest extends TestCase
{
    use RefreshDatabase;

    public function test_wheel_offers_only_students_not_drawn_yet_and_a_new_cycle_brings_everyone_back(): void
    {
        $classroom = Classroom::factory()->create();
        $ana = User::factory()->create(['name' => 'Ana Lima']);
        $caio = User::factory()->create(['name' => 'Caio Souza']);
        Enrollment::factory()->for($classroom)->for($ana)->create();
        Enrollment::factory()->for($classroom)->for($caio)->create();
        Enrollment::factory()->create();
        $everyone = [['id' => $ana->id, 'label' => 'Ana L.'], ['id' => $caio->id, 'label' => 'Caio S.']];

        $tools = Livewire::actingAs($classroom->teacher)->test(Tools::class, ['classroom' => $classroom]);
        $this->assertSame($everyone, $tools->viewData('wheelEntries'));

        $tools->call('drawStudent')->assertHasNoErrors();
        $firstDrawn = $tools->get('drawnId');
        $this->assertSame([$firstDrawn], $tools->effects['returns']);
        $this->assertSame(
            array_values(array_diff([$ana->id, $caio->id], [$firstDrawn])),
            array_column($tools->viewData('wheelEntries'), 'id'),
        );

        $tools->call('drawStudent')->assertHasNoErrors();
        $this->assertNotSame($firstDrawn, $tools->get('drawnId'));
        $this->assertSame([], $tools->viewData('wheelEntries'));

        $tools->call('drawStudent')
            ->assertHasErrors(['draw'])
            ->assertSee('Não há alunos disponíveis neste ciclo de sorteios.');
        $this->assertDatabaseCount('audit_logs', 2);
        $this->assertDatabaseHas('audit_logs', ['classroom_id' => $classroom->id, 'action' => 'lesson.drawn']);

        $tools->call('resetDraw')->assertHasNoErrors()->assertSet('drawnId', null)->assertSet('drawnName', null);
        $this->assertSame($everyone, $tools->viewData('wheelEntries'));
    }

    public function test_wheel_escapes_the_names_and_keeps_emails_off_the_screen(): void
    {
        $classroom = Classroom::factory()->create();
        $student = User::factory()->create(['name' => '<b>Bia</b> Costa']);
        Enrollment::factory()->for($classroom)->for($student)->create();

        $tools = Livewire::actingAs($classroom->teacher)->test(Tools::class, ['classroom' => $classroom])
            ->call('drawStudent');

        $tools->assertSee('&lt;b&gt;Bia&lt;/b&gt; C.', false)
            ->assertDontSee('<b>Bia</b>', false)
            ->assertDontSee($student->email);
    }

    public function test_preset_points_are_credited_once_to_the_drawn_student_when_the_request_is_repeated(): void
    {
        $classroom = Classroom::factory()->create(['point_presets' => [['label' => 'Respondeu no quadro', 'points' => 7]]]);
        $student = Enrollment::factory()->for($classroom)->create()->user;
        $tools = Livewire::actingAs($classroom->teacher)->test(Tools::class, ['classroom' => $classroom])
            ->call('drawStudent');
        $requestBeforeTheAward = $tools->snapshot;

        $tools->call('awardDrawn', 0)->assertHasNoErrors()->assertDispatched('toast');
        $tools->snapshot = $requestBeforeTheAward;
        $tools->call('awardDrawn', 0)->assertHasNoErrors();

        $this->assertDatabaseCount('classroom_point_entries', 1);
        $this->assertDatabaseHas('classroom_point_entries', [
            'classroom_id' => $classroom->id,
            'user_id' => $student->id,
            'actor_id' => $classroom->teacher_id,
            'amount' => 7,
            'reason' => 'Respondeu no quadro',
        ]);
        $this->assertDatabaseHas('audit_logs', ['classroom_id' => $classroom->id, 'action' => 'reward.points_awarded']);
    }

    public function test_same_preset_is_credited_once_per_draw_while_another_preset_still_counts(): void
    {
        $classroom = Classroom::factory()->create(['point_presets' => [
            ['label' => 'Respondeu no quadro', 'points' => 7],
            ['label' => 'Ajudou um colega', 'points' => 3],
        ]]);
        $student = Enrollment::factory()->for($classroom)->create()->user;
        $tools = Livewire::actingAs($classroom->teacher)->test(Tools::class, ['classroom' => $classroom])
            ->call('drawStudent');

        $tools->call('awardDrawn', 0)->call('awardDrawn', 0)->call('awardDrawn', 1)->assertHasNoErrors();

        $this->assertDatabaseCount('classroom_point_entries', 2);
        $this->assertDatabaseHas('classroom_point_entries', ['user_id' => $student->id, 'amount' => 7, 'reason' => 'Respondeu no quadro']);
        $this->assertDatabaseHas('classroom_point_entries', ['user_id' => $student->id, 'amount' => 3, 'reason' => 'Ajudou um colega']);
    }

    public function test_preset_points_need_a_drawn_student_and_a_preset_of_the_classroom(): void
    {
        $classroom = Classroom::factory()->create();
        Enrollment::factory()->for($classroom)->create();

        Livewire::actingAs($classroom->teacher)->test(Tools::class, ['classroom' => $classroom])
            ->call('awardDrawn', 0)->assertStatus(422);
        Livewire::test(Tools::class, ['classroom' => $classroom])
            ->call('drawStudent')->call('awardDrawn', 99)->assertStatus(422);

        $this->assertDatabaseCount('classroom_point_entries', 0);
    }

    public function test_preset_points_are_refused_after_the_classroom_is_archived(): void
    {
        $classroom = Classroom::factory()->create();
        Enrollment::factory()->for($classroom)->create();
        $tools = Livewire::actingAs($classroom->teacher)->test(Tools::class, ['classroom' => $classroom])
            ->call('drawStudent');
        $classroom->status = ClassroomStatus::Archived;
        $classroom->save();

        $tools->call('awardDrawn', 0)
            ->assertHasErrors(['tools'])
            ->assertSee('Reative a turma para usar as ferramentas de aula.');

        $this->assertDatabaseCount('classroom_point_entries', 0);
    }

    public function test_preset_points_are_refused_when_the_drawn_student_left_the_classroom(): void
    {
        $classroom = Classroom::factory()->create();
        $enrollment = Enrollment::factory()->for($classroom)->create();
        $tools = Livewire::actingAs($classroom->teacher)->test(Tools::class, ['classroom' => $classroom])
            ->call('drawStudent');
        $enrollment->delete();

        $tools->call('awardDrawn', 0)
            ->assertHasErrors(['draw'])
            ->assertSee('Escolha um aluno matriculado nesta turma.');

        $this->assertDatabaseCount('classroom_point_entries', 0);
    }

    public function test_only_the_teacher_of_the_classroom_awards_points_from_the_wheel(): void
    {
        $classroom = Classroom::factory()->create();
        $student = Enrollment::factory()->for($classroom)->create()->user;
        $tools = Livewire::actingAs($classroom->teacher)->test(Tools::class, ['classroom' => $classroom])
            ->call('drawStudent');
        $requestOfTheTeacher = $tools->snapshot;

        $this->actingAs($student);
        $tools->call('awardDrawn', 0)->assertForbidden();
        $this->actingAs(Classroom::factory()->create()->teacher);
        $tools->snapshot = $requestOfTheTeacher;
        $tools->call('awardDrawn', 0)->assertStatus(404);

        $this->assertDatabaseCount('classroom_point_entries', 0);
    }

    public function test_students_and_teachers_of_other_classrooms_cannot_open_the_lesson_tools(): void
    {
        $classroom = Classroom::factory()->create();
        $student = Enrollment::factory()->for($classroom)->create()->user;

        Livewire::actingAs($student)->test(Tools::class, ['classroom' => $classroom])->assertForbidden();
        Livewire::actingAs(Classroom::factory()->create()->teacher)->test(Tools::class, ['classroom' => $classroom])->assertStatus(404);
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function pollTemplates(): array
    {
        return collect(Tools::POLL_TEMPLATES)
            ->mapWithKeys(fn (array $template): array => [$template['label'] => [$template['question'], $template['options']]])
            ->all();
    }

    /**
     * @param  list<string>  $options
     */
    #[DataProvider('pollTemplates')]
    public function test_poll_template_is_offered_and_publishes_a_poll_with_its_alternatives(string $question, array $options): void
    {
        $classroom = Classroom::factory()->create();

        Livewire::actingAs($classroom->teacher)->test(Tools::class, ['classroom' => $classroom])
            ->assertSee($question)
            ->set('pollQuestion', $question)
            ->set('pollOptions', implode("\n", $options))
            ->call('publishPoll')->assertHasNoErrors();

        $poll = $classroom->posts()->where('type', PostType::Poll)->sole();
        $this->assertSame($question, $poll->title);
        $this->assertSame($options, $poll->poll_options);
    }

    public function test_poll_started_from_a_template_is_refused_when_edited_down_to_one_alternative(): void
    {
        $classroom = Classroom::factory()->create();

        Livewire::actingAs($classroom->teacher)->test(Tools::class, ['classroom' => $classroom])
            ->set('pollQuestion', 'Entenderam o conteúdo?')
            ->set('pollOptions', 'Sim')
            ->call('publishPoll')
            ->assertHasErrors(['pollOptions'])
            ->assertSee('Informe de 2 a 6 alternativas diferentes, uma por linha, com até 120 caracteres cada.');

        $this->assertDatabaseCount('posts', 0);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function reflectionTemplates(): array
    {
        return collect(Tools::REFLECTION_TEMPLATES)
            ->mapWithKeys(fn (array $template): array => [$template['label'] => [$template['title'], $template['instructions']]])
            ->all();
    }

    #[DataProvider('reflectionTemplates')]
    public function test_reflection_template_is_offered_and_publishes_a_reflection_with_its_guidance(string $title, string $instructions): void
    {
        $classroom = Classroom::factory()->create();

        Livewire::actingAs($classroom->teacher)->test(Tools::class, ['classroom' => $classroom])
            ->assertSee($title)
            ->set('reflectionTitle', $title)
            ->set('reflectionInstructions', $instructions)
            ->call('publishReflection')->assertHasNoErrors();

        $this->assertDatabaseHas('posts', [
            'classroom_id' => $classroom->id,
            'type' => PostType::Reflection->value,
            'title' => $title,
            'body' => $instructions,
        ]);
    }

    public function test_reflection_started_from_a_template_is_refused_when_the_title_is_erased(): void
    {
        $classroom = Classroom::factory()->create();

        Livewire::actingAs($classroom->teacher)->test(Tools::class, ['classroom' => $classroom])
            ->set('reflectionTitle', '')
            ->set('reflectionInstructions', 'Conte o que você aprendeu.')
            ->call('publishReflection')
            ->assertHasErrors(['reflectionTitle' => 'required']);

        $this->assertDatabaseCount('posts', 0);
    }
}
