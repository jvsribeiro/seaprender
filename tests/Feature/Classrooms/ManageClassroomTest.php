<?php

namespace Tests\Feature\Classrooms;

use App\Actions\Classrooms\ManageRewards;
use App\Actions\Posts\PublishPost;
use App\Enums\AptitudeLevel;
use App\Enums\ClassroomStatus;
use App\Enums\PostType;
use App\Livewire\Classrooms\Feed;
use App\Livewire\Classrooms\Form;
use App\Livewire\Classrooms\Show;
use App\Models\Aptitude;
use App\Models\Assessment;
use App\Models\AuditLog;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\FinalReview;
use App\Models\Post;
use App\Models\User;
use App\Notifications\ClassroomNotice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class ManageClassroomTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_creates_a_classroom_with_an_enrollment_code(): void
    {
        $teacher = User::factory()->teacher()->create();

        Livewire::actingAs($teacher)->test(Form::class)
            ->set('name', 'Programação Web T1')
            ->set('course', 'Técnico em Informática')
            ->set('curricular_unit', 'Desenvolvimento Web')
            ->set('period', 'Noite')
            ->set('starts_on', '2026-02-02')
            ->set('ends_on', '2026-07-10')
            ->call('save')
            ->assertHasNoErrors();

        $classroom = Classroom::sole();

        $this->assertTrue($classroom->teacher->is($teacher));
        $this->assertSame(8, strlen($classroom->enrollment_code));
        $this->assertFalse($classroom->is_public);
        $this->assertTrue($classroom->trail_enabled);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $teacher->id, 'action' => 'classroom.created']);
    }

    public function test_teacher_creates_a_public_classroom_listed_in_the_catalog(): void
    {
        $teacher = User::factory()->teacher()->create();

        Livewire::actingAs($teacher)->test(Form::class)
            ->set('name', 'Programação Web T1')
            ->set('course', 'Técnico em Informática')
            ->set('curricular_unit', 'Desenvolvimento Web')
            ->set('starts_on', '2026-02-02')
            ->set('ends_on', '2026-07-10')
            ->set('is_public', true)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue(Classroom::sole()->is_public);
        $this->actingAs(User::factory()->create())->get(route('classrooms.browse'))->assertSee('Programação Web T1');
    }

    public function test_teacher_turns_a_public_classroom_private(): void
    {
        $classroom = Classroom::factory()->public()->create();

        Livewire::actingAs($classroom->teacher)->test(Form::class, ['classroom' => $classroom])
            ->assertSet('is_public', true)
            ->set('is_public', false)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertFalse($classroom->refresh()->is_public);
        $this->actingAs(User::factory()->create())->get(route('classrooms.browse'))->assertDontSee($classroom->name);
    }

    public function test_teacher_turns_the_trail_off_and_on_again_without_losing_the_assessments(): void
    {
        $classroom = Classroom::factory()->create();
        $student = Enrollment::factory()->for($classroom)->create()->user;
        $aptitude = Aptitude::factory()->for($classroom)->create();
        $assessment = Assessment::factory()->for($classroom)->for($student, 'student')->rating($aptitude, AptitudeLevel::WithHelp)->create(['title' => 'Projeto do cardápio']);
        $people = [$classroom->teacher, $student, User::factory()->admin()->create()];

        Livewire::actingAs($classroom->teacher)->test(Form::class, ['classroom' => $classroom])
            ->assertSet('trail_enabled', true)->set('trail_enabled', false)
            ->call('save')->assertHasNoErrors();

        foreach ($people as $person) {
            Livewire::actingAs($person)->test(Show::class, ['classroom' => $classroom->refresh()])
                ->assertViewHas('tabs', fn (array $tabs): bool => ! array_key_exists('trilha', $tabs))
                ->assertDontSee('sem o relatório final da trilha');
        }

        Livewire::actingAs($classroom->teacher)->test(Form::class, ['classroom' => $classroom])
            ->assertSet('trail_enabled', false)->set('trail_enabled', true)
            ->call('save')->assertHasNoErrors();

        foreach ($people as $person) {
            Livewire::actingAs($person)->test(Show::class, ['classroom' => $classroom->refresh()])
                ->assertViewHas('tabs', fn (array $tabs): bool => array_key_exists('trilha', $tabs));
        }

        $this->assertModelExists($assessment);
        $this->actingAs($student)->get(route('classrooms.show', [$classroom, 'aba' => 'trilha']))->assertOk()->assertSee('Projeto do cardápio');
    }

    public function test_classroom_cannot_end_before_it_starts(): void
    {
        Livewire::actingAs(User::factory()->teacher()->create())->test(Form::class)
            ->set('name', 'Turma')
            ->set('course', 'Curso')
            ->set('curricular_unit', 'Unidade')
            ->set('starts_on', '2026-07-10')
            ->set('ends_on', '2026-02-02')
            ->call('save')
            ->assertHasErrors(['ends_on'])
            ->assertSee('O campo término precisa ser igual ou posterior a');

        $this->assertDatabaseCount('classrooms', 0);
    }

    public function test_period_outside_the_list_is_refused(): void
    {
        Livewire::actingAs(User::factory()->teacher()->create())->test(Form::class)
            ->set('period', 'Madrugada')
            ->call('save')
            ->assertHasErrors(['period']);
    }

    public function test_student_cannot_open_the_creation_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('classrooms.create'))
            ->assertForbidden()
            ->assertSee('Acesso negado');
    }

    public function test_teacher_edits_their_classroom(): void
    {
        $classroom = Classroom::factory()->create();

        Livewire::actingAs($classroom->teacher)->test(Form::class, ['classroom' => $classroom])
            ->assertSet('name', $classroom->name)
            ->set('name', 'Novo nome')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Novo nome', $classroom->refresh()->name);
    }

    public function test_another_teacher_gets_not_found_for_the_classroom(): void
    {
        $classroom = Classroom::factory()->create();

        $this->actingAs(User::factory()->teacher()->create());

        $this->get(route('classrooms.show', $classroom))->assertNotFound();
        $this->get(route('classrooms.edit', $classroom))->assertNotFound();
    }

    public function test_teacher_lists_only_their_classrooms(): void
    {
        $classroom = Classroom::factory()->create(['name' => 'Minha turma']);
        Classroom::factory()->create(['name' => 'Turma de outra pessoa']);

        $this->actingAs($classroom->teacher)
            ->get(route('classrooms.index'))
            ->assertSee('Minha turma')
            ->assertDontSee('Turma de outra pessoa');
    }

    public function test_enrolled_student_does_not_see_roster_or_code(): void
    {
        $classroom = Classroom::factory()->create();
        $student = Enrollment::factory()->for($classroom)->create()->user;
        $classmate = Enrollment::factory()->for($classroom)->create()->user;

        $this->actingAs($student)
            ->get(route('classrooms.show', $classroom))
            ->assertOk()
            ->assertSee($classroom->name)
            ->assertDontSee($classmate->email)
            ->assertDontSee($classroom->enrollment_code);
    }

    public function test_student_cannot_run_teacher_actions(): void
    {
        $classroom = Classroom::factory()->create();
        $student = Enrollment::factory()->for($classroom)->create()->user;
        $code = $classroom->enrollment_code;

        Livewire::actingAs($student)->test(Show::class, ['classroom' => $classroom])
            ->call('regenerateCode')
            ->assertForbidden();

        $this->assertSame($code, $classroom->refresh()->enrollment_code);
    }

    public function test_classroom_name_is_escaped(): void
    {
        $classroom = Classroom::factory()->create(['name' => '<script>alert(1)</script>']);

        $this->actingAs($classroom->teacher)
            ->get(route('classrooms.show', $classroom))
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }

    public function test_regenerating_the_code_invalidates_the_old_one(): void
    {
        $classroom = Classroom::factory()->create();
        $code = $classroom->enrollment_code;

        Livewire::actingAs($classroom->teacher)->test(Show::class, ['classroom' => $classroom])
            ->call('regenerateCode');

        $this->assertNotSame($code, $classroom->refresh()->enrollment_code);
        $this->assertDatabaseHas('audit_logs', ['action' => 'classroom.code_regenerated']);
    }

    public function test_archived_classroom_can_be_reactivated_and_blocks_new_students_meanwhile(): void
    {
        $classroom = Classroom::factory()->create();

        $page = Livewire::actingAs($classroom->teacher)->test(Show::class, ['classroom' => $classroom])
            ->call('toggleArchived');

        $this->assertSame(ClassroomStatus::Archived, $classroom->refresh()->status);

        $page->set('studentName', 'Ana')
            ->set('studentEmail', 'ana@example.test')
            ->call('addStudent')
            ->assertHasErrors(['classroom']);

        $this->assertDatabaseMissing('users', ['email' => 'ana@example.test']);

        $page->call('toggleArchived');

        $this->assertSame(ClassroomStatus::Active, $classroom->refresh()->status);
    }

    public function test_closed_classroom_stays_readable_for_students_without_taking_reactions(): void
    {
        $classroom = Classroom::factory()->archived()->create(['name' => 'Turma de 2025']);
        $student = Enrollment::factory()->for($classroom)->create()->user;
        $post = Post::factory()->for($classroom)->create(['title' => 'Revisão final']);

        $this->actingAs($student)->get(route('classrooms.index'))
            ->assertOk()->assertSeeInOrder(['Turmas encerradas', 'Turma de 2025']);
        $this->actingAs($student)->get(route('classrooms.show', $classroom))
            ->assertOk()->assertSee('Turma encerrada.')->assertSee('Revisão final');

        Livewire::actingAs($student)->test(Feed::class, ['classroom' => $classroom])
            ->call('react', $post->id, 'heart')
            ->assertDispatched('toast', message: 'A turma foi encerrada: dá para ver tudo, mas não reagir.');

        $this->assertDatabaseCount('post_likes', 0);
    }

    public function test_teacher_deletes_a_closed_classroom_for_good_after_typing_its_name(): void
    {
        Storage::fake('local');
        $classroom = Classroom::factory()->create(['name' => 'Turma de teste']);
        $student = Enrollment::factory()->for($classroom)->create()->user;
        $otherClassroom = Enrollment::factory()->for($student)->create()->classroom;
        $post = app(PublishPost::class)->handle($classroom->teacher, $classroom, ['type' => PostType::Slide, 'title' => 'Apostila'], UploadedFile::fake()->create('apostila.pdf', 10));
        app(ManageRewards::class)->award($classroom->teacher, $classroom, $student->id, 5, 'Participou', (string) Str::uuid());
        $student->notify(ClassroomNotice::pointsEarned($otherClassroom, 3, 'Outra turma'));
        Assessment::factory()->for($classroom)->for($student, 'student')->rating(Aptitude::factory()->for($classroom)->create(), AptitudeLevel::WithHelp)->create();
        FinalReview::factory()->for($classroom)->for($student, 'student')->create();

        Livewire::actingAs($student)->test(Show::class, ['classroom' => $classroom])
            ->set('deleteConfirmation', 'Turma de teste')->call('deleteClassroom')->assertForbidden();

        $page = Livewire::actingAs($classroom->teacher)->test(Show::class, ['classroom' => $classroom])
            ->set('deleteConfirmation', 'Turma de teste')->call('deleteClassroom')
            ->assertHasErrors(['deleteConfirmation']);
        $this->assertModelExists($classroom);

        $page->call('toggleArchived')
            ->set('deleteConfirmation', 'turma de teste')->call('deleteClassroom')
            ->assertHasErrors(['deleteConfirmation']);
        $this->assertModelExists($classroom);

        $page->set('deleteConfirmation', ' Turma de teste ')->call('deleteClassroom')
            ->assertRedirect(route('classrooms.index'));

        $this->assertModelMissing($classroom);
        $this->assertDatabaseMissing('enrollments', ['classroom_id' => $classroom->id]);
        $this->assertDatabaseMissing('posts', ['classroom_id' => $classroom->id]);
        $this->assertDatabaseMissing('classroom_point_entries', ['classroom_id' => $classroom->id]);
        $this->assertDatabaseEmpty('aptitudes');
        $this->assertDatabaseEmpty('assessments');
        $this->assertDatabaseEmpty('final_reviews');
        Storage::disk('local')->assertMissing($post->file_path);
        $this->assertSame(['Outra turma'], $student->notifications()->get()->pluck('data.body')->all());
        $this->assertDatabaseHas('audit_logs', ['action' => 'classroom.deleted', 'classroom_id' => null]);
        $this->assertSame('Turma de teste', AuditLog::where('action', 'classroom.deleted')->sole()->metadata['name']);
        $this->assertModelExists($otherClassroom);
    }
}
