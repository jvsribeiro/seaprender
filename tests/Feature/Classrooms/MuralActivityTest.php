<?php

namespace Tests\Feature\Classrooms;

use App\Actions\Forms\PublishForm;
use App\Enums\PostType;
use App\Livewire\Classrooms\Feed;
use App\Livewire\Classrooms\Progress;
use App\Livewire\Classrooms\Tools;
use App\Livewire\MyActivities;
use App\Models\AuditLog;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Form;
use App\Models\Post;
use App\Models\Quiz;
use App\Models\User;
use App\Support\ClassroomProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class MuralActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_chooses_whether_a_new_post_counts_as_an_activity(): void
    {
        $classroom = Classroom::factory()->create();

        Livewire::actingAs($classroom->teacher)->test(Feed::class, ['classroom' => $classroom])
            ->call('compose')
            ->assertSet('countsAsActivity', false)
            ->set('type', PostType::Exercise->value)->assertSet('countsAsActivity', true)
            ->set('type', PostType::Link->value)->assertSet('countsAsActivity', false)
            ->assertDontSee('Entrega (opcional)')
            ->set('countsAsActivity', true)->assertSee('Entrega (opcional)')
            ->set('type', PostType::Slide->value)->assertSet('countsAsActivity', true)
            ->set('title', 'Slides para estudar')->set('url', 'https://example.test/slides')->set('dueOn', '2026-12-20')
            ->call('publish')->assertHasNoErrors()
            ->assertSet('countsAsActivity', false)
            ->assertSee('Conta como atividade');

        $post = Post::sole();
        $this->assertTrue($post->counts_as_activity);
        $this->assertSame('2026-12-20', $post->due_on->toDateString());
    }

    public function test_notice_keeps_no_delivery_date_typed_before_the_teacher_changed_the_type(): void
    {
        $classroom = Classroom::factory()->create();

        Livewire::actingAs($classroom->teacher)->test(Feed::class, ['classroom' => $classroom])
            ->set('type', PostType::Activity->value)->set('dueOn', '2026-12-20')
            ->set('type', PostType::Announcement->value)->set('title', 'Aula cancelada')
            ->call('publish')->assertHasNoErrors();

        $post = Post::sole();
        $this->assertFalse($post->counts_as_activity);
        $this->assertNull($post->due_on);
    }

    public function test_student_marks_an_activity_as_done_and_can_take_it_back(): void
    {
        $this->travelTo('2026-03-10 09:00:00');
        $classroom = Classroom::factory()->create();
        $student = Enrollment::factory()->for($classroom)->create()->user;
        $activity = Post::factory()->for($classroom)->create(['type' => PostType::Activity, 'title' => 'Ler o capítulo 2', 'due_on' => '2026-03-20']);
        Post::factory()->for($classroom)->create(['title' => 'Aviso de prova']);

        Livewire::actingAs($student)->test(MyActivities::class)
            ->call('open')
            ->assertSee('0 de 1')
            ->assertSeeHtmlInOrder(['O que falta fazer (1)', 'Ler o capítulo 2', 'Entrega até 20/03/2026', 'href="'.route('classrooms.show', $classroom).'#post-'.$activity->id.'"'])
            ->assertDontSee('Aviso de prova');

        $feed = Livewire::test(Feed::class, ['classroom' => $classroom])
            ->assertSee('Marcar como feita')
            ->call('markDone', $activity->id)->assertHasNoErrors()->assertDispatched('activities-changed')
            ->call('markDone', $activity->id)->assertHasNoErrors()
            ->assertSeeHtmlInOrder(['Feita em', '10/03/2026', 'Desmarcar'])
            ->assertDontSee('Marcar como feita');

        $this->assertSame(['completed' => 1, 'total' => 1], ClassroomProgress::forStudent($student));
        $this->assertDatabaseCount('post_responses', 1);
        $this->assertSame(1, AuditLog::query()->where('action', 'post.activity_done')->count());

        $feed->call('undoDone', $activity->id)->assertSee('Marcar como feita');

        $this->assertSame(['completed' => 0, 'total' => 1], ClassroomProgress::forStudent($student));
    }

    public function test_teacher_sees_who_still_has_to_do_the_activity(): void
    {
        $classroom = Classroom::factory()->create();
        $activity = Post::factory()->for($classroom)->create(['type' => PostType::Activity]);
        [$finished] = collect(['Ana Terminou', 'Bia Pendente'])->map(fn (string $name): User => Enrollment::factory()->for($classroom)->for(User::factory()->state(['name' => $name]))->create()->user);
        $this->respond($activity, $finished);

        Livewire::actingAs($classroom->teacher)->test(Feed::class, ['classroom' => $classroom])
            ->assertSeeHtmlInOrder(['Feita por 1 de 2', 'Ainda não fizeram:', 'Bia Pendente', 'Visto por'])
            ->assertDontSee('Marcar como feita');

        Livewire::actingAs($finished)->test(Feed::class, ['classroom' => $classroom])
            ->assertDontSee('Feita por')
            ->assertDontSee('Bia Pendente');
    }

    public function test_teacher_changes_whether_a_published_post_counts_without_losing_what_was_done(): void
    {
        $classroom = Classroom::factory()->create();
        $student = Enrollment::factory()->for($classroom)->create()->user;
        $post = Post::factory()->for($classroom)->create(['title' => 'Assistir ao vídeo']);

        $feed = Livewire::actingAs($classroom->teacher)->test(Feed::class, ['classroom' => $classroom])
            ->assertDontSee('Conta como atividade')
            ->call('toggleActivity', $post->id)
            ->assertSee('Conta como atividade');
        $this->respond($post, $student);

        $this->assertSame(['completed' => 1, 'total' => 1], ClassroomProgress::forStudent($student));

        $feed->call('toggleActivity', $post->id)->assertDontSee('Conta como atividade');

        $this->assertSame(['completed' => 0, 'total' => 0], ClassroomProgress::forStudent($student));

        $feed->call('toggleActivity', $post->id);

        $this->assertSame(['completed' => 1, 'total' => 1], ClassroomProgress::forStudent($student));
        $this->assertSame(['post.activity_on', 'post.activity_off', 'post.activity_on'], AuditLog::query()->where('subject_id', $post->id)->oldest('id')->pluck('action')->all());
    }

    public function test_quiz_and_form_leave_the_progress_when_their_post_stops_counting(): void
    {
        $classroom = Classroom::factory()->create();
        $student = Enrollment::factory()->for($classroom)->create()->user;
        $quiz = Quiz::factory()->for($classroom)->published()->create(['title' => 'Quiz de treino']);
        $quizPost = Post::factory()->for($classroom)->create(['type' => PostType::Quiz, 'quiz_id' => $quiz->id]);
        app(PublishForm::class)->handle($classroom->teacher, Form::factory()->for($classroom)->create(['title' => 'Pesquisa']));
        $formPost = Post::query()->whereNotNull('form_id')->sole();

        $this->assertSame(['completed' => 0, 'total' => 2], ClassroomProgress::forStudent($student));

        Livewire::actingAs($classroom->teacher)->test(Feed::class, ['classroom' => $classroom])
            ->call('toggleActivity', $quizPost->id)
            ->call('toggleActivity', $formPost->id);

        $this->assertSame(['completed' => 0, 'total' => 0], ClassroomProgress::forStudent($student));
        $this->assertSame([], ClassroomProgress::activities($classroom)->all());
    }

    public function test_poll_and_reflection_tools_publish_without_counting_when_the_teacher_prefers(): void
    {
        $classroom = Classroom::factory()->create();
        $student = Enrollment::factory()->for($classroom)->create()->user;

        Livewire::actingAs($classroom->teacher)->test(Tools::class, ['classroom' => $classroom])
            ->set('pollQuestion', 'Entenderam?')->set('pollOptions', "Sim\nNão")->set('pollCounts', false)
            ->call('publishPoll')->assertHasNoErrors()
            ->set('reflectionTitle', 'Como foi a aula?')->set('reflectionCounts', false)
            ->call('publishReflection')->assertHasNoErrors();

        $this->assertSame(['completed' => 0, 'total' => 0], ClassroomProgress::forStudent($student));
        $this->respond(Post::query()->where('type', PostType::Reflection)->sole(), $student, 'Aprendi a criar links.');
        Livewire::actingAs($student)->test(Progress::class, ['classroom' => $classroom])
            ->assertSeeInOrder(['Meus resumos', 'Como foi a aula?', 'Aprendi a criar links.']);
    }

    public function test_only_a_student_of_the_classroom_marks_an_activity(): void
    {
        $classroom = Classroom::factory()->create();
        $student = Enrollment::factory()->for($classroom)->create()->user;
        $activity = Post::factory()->for($classroom)->create(['type' => PostType::Activity]);
        $notice = Post::factory()->for($classroom)->create();
        $elsewhere = Post::factory()->create(['type' => PostType::Activity]);

        Livewire::actingAs($classroom->teacher)->test(Feed::class, ['classroom' => $classroom])->call('markDone', $activity->id)->assertForbidden();
        Livewire::actingAs($student)->test(Feed::class, ['classroom' => $classroom])->call('markDone', $elsewhere->id)->assertNotFound();
        Livewire::actingAs($student)->test(Feed::class, ['classroom' => $classroom])->call('markDone', $notice->id)->assertStatus(422);

        $this->assertDatabaseCount('post_responses', 0);
    }

    public function test_archived_classroom_refuses_new_marks(): void
    {
        $classroom = Classroom::factory()->archived()->create();
        $student = Enrollment::factory()->for($classroom)->create()->user;
        $activity = Post::factory()->for($classroom)->create(['type' => PostType::Activity]);

        Livewire::actingAs($student)->test(Feed::class, ['classroom' => $classroom])
            ->assertDontSee('Marcar como feita')
            ->call('markDone', $activity->id)
            ->assertHasErrors(['classroom']);

        $this->assertDatabaseCount('post_responses', 0);
    }

    #[TestWith([PostType::Draw])]
    #[TestWith([PostType::Groups])]
    #[TestWith([PostType::LiveInvitation])]
    public function test_results_and_invitations_never_count_as_activities(PostType $type): void
    {
        $classroom = Classroom::factory()->create();
        $post = Post::factory()->for($classroom)->create(['type' => $type]);

        Livewire::actingAs($classroom->teacher)->test(Feed::class, ['classroom' => $classroom])
            ->assertDontSee('Contar como atividade')
            ->call('toggleActivity', $post->id)
            ->assertStatus(422);

        $this->assertFalse($post->refresh()->counts_as_activity);
    }

    public function test_student_cannot_choose_what_counts_as_an_activity(): void
    {
        $classroom = Classroom::factory()->create();
        $student = Enrollment::factory()->for($classroom)->create()->user;
        $activity = Post::factory()->for($classroom)->create(['type' => PostType::Activity]);

        Livewire::actingAs($student)->test(Feed::class, ['classroom' => $classroom])
            ->call('toggleActivity', $activity->id)
            ->assertForbidden();

        $this->assertTrue($activity->refresh()->counts_as_activity);
    }

    public function test_link_to_an_older_post_opens_its_page_of_the_mural(): void
    {
        $classroom = Classroom::factory()->create();
        $student = Enrollment::factory()->for($classroom)->create()->user;
        $oldest = Post::factory()->for($classroom)->create(['title' => 'A mais antiga']);
        $pinned = Post::factory()->for($classroom)->create(['title' => 'A fixada']);
        $pinned->forceFill(['pinned_at' => now()])->save();
        Post::factory()->for($classroom)->count(10)->create();

        Livewire::actingAs($student)->test(Feed::class, ['classroom' => $classroom])
            ->assertDontSee('A mais antiga')
            ->call('openPost', $oldest->id)->assertSee('A mais antiga')
            ->call('openPost', $pinned->id)->assertSee('A fixada')->assertDontSee('A mais antiga')
            ->call('openPost', Post::factory()->create(['title' => 'De outra turma'])->id)
            ->assertDispatched('toast', message: 'Esta publicação não está mais no mural.');
    }

    private function respond(Post $post, User $student, ?string $summary = null): void
    {
        DB::table('post_responses')->insert(['post_id' => $post->id, 'user_id' => $student->id, 'summary' => $summary, 'created_at' => now(), 'updated_at' => now()]);
    }
}
