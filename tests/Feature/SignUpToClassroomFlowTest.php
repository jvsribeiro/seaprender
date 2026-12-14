<?php

namespace Tests\Feature;

use App\Actions\Classrooms\ManageRewards;
use App\Enums\EnrollmentStatus;
use App\Enums\UserRole;
use App\Livewire\Admin\Users;
use App\Livewire\Classrooms\Form;
use App\Livewire\Classrooms\JoinForm;
use App\Livewire\Classrooms\Show;
use App\Livewire\Classrooms\StudentActivity;
use App\Models\Classroom;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The whole path a school goes through: sign up, confirm the e-mail, become a teacher, open classes,
 * ask to enter with the code, approve the student and follow where their SenaCoins came from.
 */
class SignUpToClassroomFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_accounts_reach_an_approved_student_with_points_in_a_private_classroom(): void
    {
        $admin = User::factory()->admin()->create();

        $carla = $this->signUpAndConfirm('Carla Mendes', 'carla@example.test');

        $this->assertSame(UserRole::Student, $carla->role);

        Livewire::actingAs($admin)->test(Users::class)
            ->call('changeRole', $carla->id, UserRole::Teacher->value)
            ->set('area', 'Informática')
            ->call('saveArea')
            ->assertHasNoErrors();

        $this->assertSame(UserRole::Teacher, $carla->refresh()->role);

        $this->createClassroom($carla, 'Programação Web T1', public: false);
        $this->createClassroom($carla, 'Lógica Aberta T2', public: true);
        $private = Classroom::where('name', 'Programação Web T1')->sole();

        $davi = $this->signUpAndConfirm('Davi Lima', 'davi@example.test');

        $this->actingAs($davi)->get(route('classrooms.browse'))
            ->assertOk()
            ->assertSee('Lógica Aberta T2')
            ->assertDontSee('Programação Web T1');

        Livewire::actingAs($davi)->test(JoinForm::class)
            ->set('code', $private->enrollment_code)
            ->call('join')
            ->assertRedirect(route('classrooms.index'));

        $request = $private->enrollments()->sole();
        $this->assertSame(EnrollmentStatus::Pending, $request->status);
        $this->actingAs($davi)->get(route('classrooms.show', $private))->assertNotFound();
        $this->actingAs($davi)->get(route('classrooms.index'))->assertSee('Esperando o professor aprovar')->assertSee('Programação Web T1');
        $this->assertSame('Pedido para entrar na turma', $carla->unreadNotifications()->sole()->data['title']);

        Livewire::actingAs($carla)->test(Show::class, ['classroom' => $private])
            ->set('tab', 'aprovacao')
            ->assertSee('Davi Lima')
            ->call('reviewEnrollment', $request->id, true)
            ->assertHasNoErrors();

        $this->assertSame('Entrada aprovada', $davi->unreadNotifications()->sole()->data['title']);
        $this->actingAs($davi)->get(route('classrooms.show', $private))->assertOk()->assertSee('Programação Web T1');

        app(ManageRewards::class)->award($carla, $private, $davi->id, 10, 'Participou da aula', (string) Str::uuid());

        Livewire::actingAs($carla)->test(StudentActivity::class, ['classroom' => $private, 'studentId' => $davi->id])
            ->assertSeeInOrder(['Davi Lima', 'De onde vieram os SenaCoins', '+10', 'Participou da aula', 'Dado por Carla Mendes']);
    }

    /**
     * Sign up as a visitor, follow the link of the confirmation e-mail and leave the account.
     * The guards are forgotten first, so an account used earlier in the test does not stay signed in.
     */
    private function signUpAndConfirm(string $name, string $email): User
    {
        $this->app['auth']->forgetGuards();

        $this->post('/register', [
            'name' => $name,
            'email' => $email,
            'password' => 'senha-de-teste-123',
            'password_confirmation' => 'senha-de-teste-123',
        ])->assertRedirect('/painel');
        $user = User::where('email', $email)->sole();
        $this->get(route('dashboard'))->assertRedirect(route('verification.notice'));

        $link = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($email)]);
        $this->get($link)->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertOk();
        $this->post('/logout');

        return $user->refresh();
    }

    private function createClassroom(User $teacher, string $name, bool $public): void
    {
        Livewire::actingAs($teacher)->test(Form::class)
            ->set('name', $name)
            ->set('course', 'Técnico em Informática')
            ->set('curricular_unit', 'Desenvolvimento Web')
            ->set('starts_on', '2026-02-02')
            ->set('ends_on', '2026-07-10')
            ->set('is_public', $public)
            ->call('save')
            ->assertHasNoErrors();
    }
}
