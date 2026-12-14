<?php

namespace Tests\Feature\Classrooms;

use App\Enums\EnrollmentStatus;
use App\Livewire\Classrooms\Invite;
use App\Livewire\Classrooms\JoinForm;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\User;
use App\Notifications\ClassroomNotice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class JoinByCodeTest extends TestCase
{
    use RefreshDatabase;

    public function test_lowercase_code_sends_one_request_to_the_teacher_and_keeps_the_classroom_closed(): void
    {
        $student = User::factory()->create(['name' => 'Ana Souza']);
        $classroom = Classroom::factory()->create(['enrollment_code' => 'ABCD2345']);
        Notification::fake();

        for ($attempt = 0; $attempt < 2; $attempt++) {
            Livewire::actingAs($student)->test(JoinForm::class)
                ->set('code', ' abcd2345 ')
                ->call('join')
                ->assertRedirect(route('classrooms.index'));
        }

        $this->assertDatabaseCount('enrollments', 1);
        $this->assertDatabaseHas('enrollments', ['classroom_id' => $classroom->id, 'user_id' => $student->id, 'status' => EnrollmentStatus::Pending->value]);
        $this->assertDatabaseCount('audit_logs', 1);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $student->id, 'action' => 'enrollment.requested', 'classroom_id' => $classroom->id]);
        Notification::assertSentToTimes($classroom->teacher, ClassroomNotice::class, 1);
        Notification::assertSentTo($classroom->teacher, ClassroomNotice::class, fn (ClassroomNotice $notice): bool => $notice->kind === ClassroomNotice::ENROLLMENT
            && $notice->body === 'Ana Souza quer entrar. Aprove ou recuse na aba Aprovação de alunos.'
            && $notice->url === route('classrooms.show', [$classroom, 'aba' => 'aprovacao'], absolute: false));
        $this->get(route('classrooms.show', $classroom))->assertNotFound();
        $this->get(route('classrooms.index'))->assertOk()->assertSee('Esperando o professor aprovar')->assertSee($classroom->name);
    }

    public function test_code_keeps_an_old_pending_request_waiting_for_the_teacher(): void
    {
        $enrollment = Enrollment::factory()->pending()->create();
        Notification::fake();

        Livewire::actingAs($enrollment->user)->test(JoinForm::class)
            ->set('code', $enrollment->classroom->enrollment_code)
            ->call('join')
            ->assertRedirect(route('classrooms.index'));

        $this->assertSame(EnrollmentStatus::Pending, $enrollment->refresh()->status);
        $this->assertDatabaseCount('audit_logs', 0);
        Notification::assertNothingSent();
    }

    public function test_code_of_a_private_classroom_sends_the_request(): void
    {
        $student = User::factory()->create();
        $classroom = Classroom::factory()->create();

        Livewire::actingAs($student)->test(JoinForm::class)
            ->set('code', $classroom->enrollment_code)
            ->call('join')
            ->assertHasNoErrors();

        $this->assertSame(EnrollmentStatus::Pending, $classroom->enrollments()->sole()->status);
    }

    public function test_invalid_and_archived_codes_are_refused_the_same_way(): void
    {
        $classroom = Classroom::factory()->archived()->create();

        foreach (['NAOEXISTE', $classroom->enrollment_code] as $code) {
            Livewire::actingAs(User::factory()->create())->test(JoinForm::class)
                ->set('code', $code)
                ->call('join')
                ->assertHasErrors(['code'])
                ->assertSee('Código inválido. Confira com o professor.');
        }

        $this->assertDatabaseCount('enrollments', 0);
    }

    public function test_removed_and_rejected_students_cannot_come_back_with_the_code(): void
    {
        $removed = Enrollment::factory()->removed()->create();
        $rejected = Enrollment::factory()->create(['status' => EnrollmentStatus::Rejected]);

        Livewire::actingAs($removed->user)->test(JoinForm::class)
            ->set('code', $removed->classroom->enrollment_code)->call('join')
            ->assertHasErrors(['code'])->assertSee('Sua matrícula nesta turma foi encerrada. Fale com o professor.');

        Livewire::actingAs($rejected->user)->test(JoinForm::class)
            ->set('code', $rejected->classroom->enrollment_code)->call('join')
            ->assertHasErrors(['code'])->assertSee('Sua solicitação foi recusada. Fale com o professor.');

        $this->assertSame(EnrollmentStatus::Removed, $removed->refresh()->status);
        $this->assertSame(EnrollmentStatus::Rejected, $rejected->refresh()->status);
    }

    public function test_teacher_cannot_join_their_own_classroom(): void
    {
        $classroom = Classroom::factory()->create();

        Livewire::actingAs($classroom->teacher)->test(JoinForm::class)
            ->set('code', $classroom->enrollment_code)
            ->call('join')
            ->assertSee('Você é o professor desta turma.');

        $this->assertDatabaseCount('enrollments', 0);
    }

    public function test_another_teacher_cannot_enter_with_a_code(): void
    {
        $classroom = Classroom::factory()->create();
        $otherTeacher = User::factory()->teacher()->create();

        Livewire::actingAs($otherTeacher)->test(JoinForm::class)
            ->set('code', $classroom->enrollment_code)
            ->call('join')
            ->assertHasErrors(['code'])
            ->assertSee('Só contas de aluno podem se inscrever em turmas.');

        $this->assertDatabaseCount('enrollments', 0);
        $this->actingAs($otherTeacher)->get(route('classrooms.show', $classroom))->assertNotFound();
    }

    public function test_guessing_codes_is_throttled(): void
    {
        $student = User::factory()->create();
        $classroom = Classroom::factory()->create();
        $form = Livewire::actingAs($student)->test(JoinForm::class);

        foreach (range(1, 10) as $attempt) {
            $form->set('code', "ERRADO{$attempt}")->call('join');
        }

        $form->set('code', $classroom->enrollment_code)
            ->call('join')
            ->assertSee('Muitas tentativas. Aguarde um minuto e tente de novo.');

        $this->assertDatabaseCount('enrollments', 0);
    }

    public function test_guessing_is_also_throttled_across_the_hour(): void
    {
        $student = User::factory()->create();
        $classroom = Classroom::factory()->create();

        foreach (range(1, 3) as $minute) {
            $form = Livewire::actingAs($student)->test(JoinForm::class);
            foreach (range(1, 10) as $attempt) {
                $form->set('code', "ERRADO{$minute}{$attempt}")->call('join');
            }
            $this->travel(61)->seconds();
        }

        Livewire::actingAs($student)->test(JoinForm::class)
            ->set('code', $classroom->enrollment_code)->call('join')
            ->assertSee('Peça o código ao professor e tente de novo mais tarde.');

        $this->assertDatabaseCount('enrollments', 0);
    }

    public function test_invite_link_shows_the_classroom_and_sends_a_request_with_its_code(): void
    {
        $student = User::factory()->create();
        $classroom = Classroom::factory()->create(['name' => 'Turma convidada', 'enrollment_code' => 'ABCD2345']);

        Livewire::actingAs($student)->test(Invite::class, ['code' => 'abcd2345'])
            ->assertSee('Turma convidada')
            ->call('join')
            ->assertRedirect(route('classrooms.index'));

        $this->assertSame(EnrollmentStatus::Pending, $classroom->enrollments()->sole()->status);
        $this->get(route('invite', 'ABCD2345'))->assertSee('Aguardando aprovação')->assertDontSee('Pedir para entrar');
    }

    public function test_invite_links_cannot_be_used_to_guess_codes(): void
    {
        $student = User::factory()->create();
        $classroom = Classroom::factory()->create(['name' => 'Turma secreta']);

        foreach (range(1, 10) as $attempt) {
            $this->actingAs($student)->get(route('invite', "ERRADO{$attempt}"))->assertSee('Convite inválido');
        }

        $this->actingAs($student)->get(route('invite', $classroom->enrollment_code))
            ->assertSee('Convite inválido')
            ->assertDontSee('Turma secreta');
        Livewire::actingAs($student)->test(JoinForm::class)
            ->set('code', $classroom->enrollment_code)->call('join')
            ->assertSee('Muitas tentativas. Aguarde um minuto e tente de novo.');

        $this->assertDatabaseCount('enrollments', 0);
    }

    public function test_invalid_invite_says_so(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('invite', 'NAOEXISTE'))
            ->assertOk()
            ->assertSee('Convite inválido');
    }

    public function test_guest_returns_to_the_invite_after_logging_in(): void
    {
        $student = User::factory()->create(['password' => 'senha-de-teste-123']);
        $url = route('invite', 'ABCD2345');

        $this->get($url)->assertRedirect('/login');

        $this->post('/login', ['email' => $student->email, 'password' => 'senha-de-teste-123'])
            ->assertRedirect($url);
    }
}
