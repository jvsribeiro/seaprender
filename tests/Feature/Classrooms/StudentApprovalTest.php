<?php

namespace Tests\Feature\Classrooms;

use App\Actions\Classrooms\JoinClassroom;
use App\Enums\EnrollmentStatus;
use App\Livewire\Classrooms\Show;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\User;
use App\Notifications\ClassroomNotice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class StudentApprovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_approves_a_request_in_the_approval_tab_and_the_student_enters(): void
    {
        $classroom = Classroom::factory()->create();
        $request = Enrollment::factory()->pending()->for($classroom)->for(User::factory()->state(['name' => 'Bia Rocha']))->create();
        Notification::fake();

        Livewire::actingAs($classroom->teacher)->test(Show::class, ['classroom' => $classroom])
            ->set('tab', 'aprovacao')
            ->assertSee('Pedidos para entrar')
            ->assertSee('Bia Rocha')
            ->call('reviewEnrollment', $request->id, true)
            ->assertDispatched('toast', message: 'Entrada aprovada. O aluno já pode abrir a turma.')
            ->assertSee('Nenhum pedido esperando');

        $this->assertSame(EnrollmentStatus::Active, $request->refresh()->status);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $classroom->teacher_id, 'action' => 'enrollment.approved', 'classroom_id' => $classroom->id]);
        Notification::assertSentTo($request->user, ClassroomNotice::class, fn (ClassroomNotice $notice): bool => $notice->title === 'Entrada aprovada'
            && $notice->url === route('classrooms.show', $classroom, absolute: false));
        $this->actingAs($request->user)->get(route('classrooms.show', $classroom))->assertOk();
    }

    public function test_refused_student_is_told_and_cannot_ask_again_with_the_code(): void
    {
        $classroom = Classroom::factory()->create();
        $request = Enrollment::factory()->pending()->for($classroom)->create();
        Notification::fake();

        Livewire::actingAs($classroom->teacher)->test(Show::class, ['classroom' => $classroom])
            ->set('tab', 'aprovacao')
            ->call('reviewEnrollment', $request->id, false)
            ->assertDispatched('toast', message: 'Pedido recusado.');

        $this->assertSame(EnrollmentStatus::Rejected, $request->refresh()->status);
        Notification::assertSentTo($request->user, ClassroomNotice::class, fn (ClassroomNotice $notice): bool => $notice->title === 'Pedido recusado');
        $this->actingAs($request->user)->get(route('classrooms.show', $classroom))->assertNotFound();
        $this->expectExceptionObject(ValidationException::withMessages(['code' => 'Sua solicitação foi recusada. Fale com o professor.']));
        app(JoinClassroom::class)->handle($request->user, $classroom->enrollment_code);
    }

    public function test_teacher_approves_a_request_refused_by_mistake(): void
    {
        $classroom = Classroom::factory()->create();
        $request = Enrollment::factory()->rejected()->for($classroom)->for(User::factory()->state(['name' => 'Caio Nunes']))->create();

        Livewire::actingAs($classroom->teacher)->test(Show::class, ['classroom' => $classroom])
            ->set('tab', 'aprovacao')
            ->assertSeeInOrder(['Pedidos recusados', 'Caio Nunes', 'Aprovar mesmo assim'])
            ->call('reviewEnrollment', $request->id, true)
            ->assertHasNoErrors();

        $this->assertSame(EnrollmentStatus::Active, $request->refresh()->status);
    }

    public function test_refusing_an_already_refused_request_changes_nothing(): void
    {
        $classroom = Classroom::factory()->create();
        $request = Enrollment::factory()->rejected()->for($classroom)->create();

        Livewire::actingAs($classroom->teacher)->test(Show::class, ['classroom' => $classroom])
            ->call('reviewEnrollment', $request->id, false)
            ->assertDispatched('toast', message: 'Esse pedido já foi analisado.');

        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_teacher_approves_every_waiting_student_at_once(): void
    {
        $classroom = Classroom::factory()->create();
        $students = Enrollment::factory()->pending()->for($classroom)->count(3)->create();
        $formerStudent = Enrollment::factory()->pending()->for($classroom)->for(User::factory()->teacher())->create();
        $otherRequest = Enrollment::factory()->pending()->create();

        Livewire::actingAs($classroom->teacher)->test(Show::class, ['classroom' => $classroom])
            ->set('tab', 'aprovacao')
            ->assertSee('Aprovar todos (4)')
            ->call('approveAll')
            ->assertDispatched('toast', message: '3 entradas aprovadas.');

        $this->assertSame(3, $classroom->activeEnrollments()->whereIn('id', $students->modelKeys())->count());
        $this->assertSame(EnrollmentStatus::Pending, $formerStudent->refresh()->status);
        $this->assertSame(EnrollmentStatus::Pending, $otherRequest->refresh()->status);
    }

    public function test_archived_classroom_keeps_its_requests_waiting(): void
    {
        $classroom = Classroom::factory()->archived()->create();
        $request = Enrollment::factory()->pending()->for($classroom)->create();

        Livewire::actingAs($classroom->teacher)->test(Show::class, ['classroom' => $classroom])
            ->set('tab', 'aprovacao')
            ->assertSee('Reative a turma para analisar os pedidos.')
            ->assertDontSee('Aprovar todos')
            ->call('approveAll')
            ->assertHasErrors(['classroom' => 'Reative a turma para analisar as solicitações.']);

        $this->assertSame(EnrollmentStatus::Pending, $request->refresh()->status);
    }

    public function test_tab_shows_how_many_requests_are_waiting(): void
    {
        $classroom = Classroom::factory()->create();
        Enrollment::factory()->pending()->for($classroom)->count(2)->create();
        Enrollment::factory()->rejected()->for($classroom)->create();

        $page = Livewire::actingAs($classroom->teacher)->test(Show::class, ['classroom' => $classroom]);

        $page->assertSeeHtml('2<span class="sr-only"> pedidos esperando</span>');
    }

    public function test_only_the_teacher_of_the_classroom_reviews_requests(): void
    {
        $classroom = Classroom::factory()->create();
        $request = Enrollment::factory()->pending()->for($classroom)->create();
        $admin = User::factory()->admin()->create();
        $student = Enrollment::factory()->for($classroom)->create()->user;

        Livewire::actingAs($admin)->test(Show::class, ['classroom' => $classroom])
            ->set('tab', 'aprovacao')
            ->assertViewHas('activeTab', 'progresso')
            ->assertDontSee('Pedidos para entrar')
            ->call('approveAll')
            ->assertForbidden();
        Livewire::actingAs($student)->test(Show::class, ['classroom' => $classroom])
            ->call('approveAll')
            ->assertForbidden();

        $this->assertSame(EnrollmentStatus::Pending, $request->refresh()->status);
    }
}
