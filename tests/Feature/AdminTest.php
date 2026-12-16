<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Livewire\Admin\Users;
use App\Livewire\Classrooms\Feed;
use App\Livewire\Classrooms\Show;
use App\Models\Classroom;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_turns_a_student_into_a_teacher_of_an_area(): void
    {
        $admin = User::factory()->admin()->create();
        $student = User::factory()->create(['name' => 'Carla Mendes']);

        $users = Livewire::actingAs($admin)->test(Users::class)
            ->call('changeRole', $student->id, UserRole::Teacher->value)
            ->assertSet('areaUserId', $student->id)
            ->assertSee('Área em que Carla dá aula')
            ->call('saveArea')
            ->assertHasErrors(['area' => 'required']);

        $this->assertSame(UserRole::Student, $student->refresh()->role);

        $users->set('area', '  Redes   de computadores ')
            ->call('saveArea')
            ->assertHasNoErrors()
            ->assertSet('areaUserId', null)
            ->assertSee('Redes de computadores');

        $student->refresh();
        $this->assertSame(UserRole::Teacher, $student->role);
        $this->assertSame('Redes de computadores', $student->teaching_area);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $admin->id, 'action' => 'user.role_changed', 'subject_id' => $student->id]);
    }

    public function test_admin_cannot_make_an_unconfirmed_account_a_teacher(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->unverified()->create(['name' => 'Carla Mendes']);

        Livewire::actingAs($admin)->test(Users::class)
            ->assertSee('E-mail não confirmado')
            ->call('changeRole', $user->id, UserRole::Teacher->value)
            ->assertHasErrors(['role'])
            ->assertSee('Esta conta ainda não confirmou o e-mail.')
            ->assertSet('areaUserId', null)
            ->call('editArea', $user->id)
            ->set('area', 'Redes')
            ->call('saveArea')
            ->assertHasErrors(['role']);

        $this->assertSame(UserRole::Student, $user->refresh()->role);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'user.role_changed']);
    }

    public function test_admin_changes_the_area_of_a_teacher_and_a_former_teacher_keeps_none(): void
    {
        $admin = User::factory()->admin()->create();
        $teacher = User::factory()->teacher()->create(['teaching_area' => 'Informática']);

        Livewire::actingAs($admin)->test(Users::class)
            ->assertSee('Informática')
            ->call('editArea', $teacher->id)
            ->assertSet('area', 'Informática')
            ->set('area', 'Gestão')
            ->call('saveArea')
            ->assertHasNoErrors()
            ->assertDispatched('toast', message: 'Área atualizada.');

        $this->assertSame('Gestão', $teacher->refresh()->teaching_area);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.teaching_area_changed', 'subject_id' => $teacher->id]);

        Livewire::actingAs($admin)->test(Users::class)
            ->call('changeRole', $teacher->id, UserRole::Student->value)
            ->assertHasNoErrors();

        $teacher->refresh();
        $this->assertSame(UserRole::Student, $teacher->role);
        $this->assertNull($teacher->teaching_area);
    }

    public function test_nobody_else_becomes_admin_while_the_admin_exists(): void
    {
        $admin = User::factory()->admin()->create();
        $teacher = User::factory()->teacher()->create();

        Livewire::actingAs($admin)->test(Users::class)
            ->assertDontSeeHtml('value="admin"')
            ->call('changeRole', $teacher->id, UserRole::Admin->value)
            ->assertHasErrors(['role'])
            ->assertSee('Já existe um administrador. O sistema tem um só.');

        $this->assertSame(UserRole::Teacher, $teacher->refresh()->role);
        $this->assertSame(1, User::query()->where('role', UserRole::Admin)->count());
    }

    public function test_admin_cannot_change_their_own_role(): void
    {
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)->test(Users::class)
            ->call('changeRole', $admin->id, UserRole::Student->value)
            ->assertHasErrors(['role'])
            ->assertSee('Você não pode alterar o próprio perfil.');

        $this->assertSame(UserRole::Admin, $admin->refresh()->role);
    }

    public function test_admin_sees_every_class_but_creates_and_edits_nothing(): void
    {
        $admin = User::factory()->admin()->create();
        $classroom = Classroom::factory()->create(['name' => 'Redes de Computadores T2']);

        $this->actingAs($admin);
        $this->get(route('classrooms.index'))->assertOk()->assertSee('Redes de Computadores T2')->assertDontSee('Nova turma');
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Nova turma');
        $this->get(route('classrooms.create'))->assertForbidden();
        $this->get(route('classrooms.edit', $classroom))->assertForbidden();
        $this->get(route('forms.create', $classroom))->assertForbidden();
        $this->get(route('quizzes.create', $classroom))->assertForbidden();
        $this->get(route('question-games.create', $classroom))->assertForbidden();

        Livewire::actingAs($admin)->test(Feed::class, ['classroom' => $classroom])
            ->call('publish')
            ->assertForbidden();

        $this->assertDatabaseCount('posts', 0);
    }

    public function test_admin_follows_a_class_from_its_reports_and_closes_and_deletes_it(): void
    {
        $admin = User::factory()->admin()->create();
        $classroom = Classroom::factory()->create(['name' => 'Redes de Computadores T2']);

        $page = Livewire::actingAs($admin)->test(Show::class, ['classroom' => $classroom])
            ->assertViewHas('tabs', fn (array $tabs): bool => array_keys($tabs) === ['progresso', 'trilha', 'alunos', 'acessos', 'auditoria'])
            ->assertViewHas('activeTab', 'progresso')
            ->assertSee('Encerrar turma')
            ->assertDontSee('Dar SenaCoins')
            ->assertDontSeeHtml(route('classrooms.edit', $classroom))
            ->call('toggleArchived')
            ->assertHasNoErrors();

        $this->assertFalse($classroom->refresh()->isActive());

        $page->set('deleteConfirmation', 'Redes de Computadores T2')
            ->call('deleteClassroom')
            ->assertRedirect(route('classrooms.index'));

        $this->assertModelMissing($classroom);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $admin->id, 'action' => 'classroom.deleted']);
    }

    public function test_unknown_role_is_refused(): void
    {
        $student = User::factory()->create();

        Livewire::actingAs(User::factory()->admin()->create())->test(Users::class)
            ->call('changeRole', $student->id, 'superuser')
            ->assertHasErrors(['role']);

        $this->assertSame(UserRole::Student, $student->refresh()->role);
    }

    public function test_teacher_and_student_cannot_reach_admin_pages(): void
    {
        foreach ([User::factory()->teacher()->create(), User::factory()->create()] as $user) {
            $this->actingAs($user);

            $this->get(route('admin.users'))->assertForbidden();
            $this->get(route('admin.audit'))->assertForbidden();
        }
    }

    public function test_audit_page_translates_actions(): void
    {
        $classroom = Classroom::factory()->create();

        Livewire::actingAs($classroom->teacher)
            ->test(Show::class, ['classroom' => $classroom])
            ->call('regenerateCode');

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.audit'))
            ->assertOk()
            ->assertSee('Código da turma trocado')
            ->assertSee($classroom->teacher->name);
    }

    public function test_command_promotes_the_first_teacher_with_an_area(): void
    {
        $user = User::factory()->create();

        $this->artisan('app:set-user-role', ['email' => $user->email, 'role' => 'teacher', '--area' => 'Informática'])->assertSuccessful();

        $user->refresh();
        $this->assertSame(UserRole::Teacher, $user->role);
        $this->assertSame('Informática', $user->teaching_area);
    }

    public function test_command_sets_the_first_admin_and_refuses_a_second_one(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();

        $this->artisan('app:set-user-role', ['email' => $first->email, 'role' => 'admin'])->assertSuccessful();
        $this->artisan('app:set-user-role', ['email' => $second->email, 'role' => 'admin'])
            ->expectsOutputToContain('Já existe um administrador.')
            ->assertFailed();

        $this->assertSame(UserRole::Admin, $first->refresh()->role);
        $this->assertSame(UserRole::Student, $second->refresh()->role);
    }

    public function test_command_finds_the_account_whatever_the_case_of_the_email(): void
    {
        $user = User::factory()->create(['email' => 'renata@example.test']);

        $this->artisan('app:set-user-role', ['email' => ' Renata@Example.TEST ', 'role' => 'teacher'])->assertSuccessful();

        $this->assertSame(UserRole::Teacher, $user->refresh()->role);
    }
}
