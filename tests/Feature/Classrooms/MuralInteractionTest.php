<?php

namespace Tests\Feature\Classrooms;

use App\Actions\Posts\CommentOnPost;
use App\Enums\PostType;
use App\Livewire\Classrooms\Comments;
use App\Livewire\Classrooms\Feed;
use App\Livewire\Classrooms\Participation;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Post;
use App\Models\PostComment;
use App\Models\User;
use App\Notifications\ClassroomNotice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class MuralInteractionTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_member_keeps_one_reaction_that_can_change_or_be_taken_back(): void
    {
        $post = Post::factory()->create();
        $student = Enrollment::factory()->for($post->classroom)->create()->user;
        $feed = Livewire::actingAs($student)->test(Feed::class, ['classroom' => $post->classroom]);

        $feed->call('react', $post->id, 'star')->call('react', $post->id, 'doubt');
        $this->assertSame(['doubt'], DB::table('post_likes')->where('post_id', $post->id)->pluck('reaction')->all());

        $feed->call('react', $post->id, 'doubt');
        $this->assertDatabaseCount('post_likes', 0);

        $feed->call('react', $post->id, 'explodir')->assertStatus(422);
        $this->assertDatabaseCount('post_likes', 0);
    }

    public function test_teacher_sees_which_students_have_a_doubt(): void
    {
        $post = Post::factory()->create();
        [$ana, $bia] = Enrollment::factory()->for($post->classroom)->count(2)->create()->pluck('user')->all();

        Livewire::actingAs($ana)->test(Feed::class, ['classroom' => $post->classroom])->call('react', $post->id, 'doubt');
        Livewire::actingAs($bia)->test(Feed::class, ['classroom' => $post->classroom])
            ->call('react', $post->id, 'heart')
            ->assertDontSee('Com dúvida:');

        Livewire::actingAs($post->classroom->teacher)->test(Feed::class, ['classroom' => $post->classroom])
            ->assertSeeInOrder(['Com dúvida:', $ana->name]);
    }

    public function test_teacher_pins_up_to_three_posts_and_they_come_first(): void
    {
        $classroom = Classroom::factory()->create();
        $student = Enrollment::factory()->for($classroom)->create()->user;
        $posts = collect(['Primeira', 'Segunda', 'Terceira', 'Quarta', 'Quinta'])
            ->map(fn (string $title) => Post::factory()->for($classroom)->create(['title' => $title]));

        $feed = Livewire::actingAs($classroom->teacher)->test(Feed::class, ['classroom' => $classroom]);
        $posts->take(4)->each(fn (Post $post) => $feed->call('togglePin', $post->id));

        $this->assertSame(3, $classroom->posts()->whereNotNull('pinned_at')->count());
        $this->assertNull($posts[3]->refresh()->pinned_at);

        Livewire::actingAs($student)->test(Feed::class, ['classroom' => $classroom])
            ->assertSeeInOrder(['Fixado', 'Quinta', 'Quarta'])
            ->call('togglePin', $posts[4]->id)
            ->assertForbidden();

        Livewire::actingAs($classroom->teacher)->test(Feed::class, ['classroom' => $classroom])->call('togglePin', $posts[0]->id);
        $this->assertNull($posts[0]->refresh()->pinned_at);
    }

    public function test_students_and_teacher_talk_in_the_comments(): void
    {
        $post = Post::factory()->create();
        [$ana, $bia] = Enrollment::factory()->for($post->classroom)->count(2)->create()->pluck('user')->all();

        Livewire::actingAs($ana)->test(Comments::class, ['post' => $post])
            ->set('body', '   ')->call('comment')->assertHasErrors(['body'])
            ->set('body', "  Professor, posso entregar em dupla?\n\n\n\n<script>alert(1)</script>  ")
            ->call('comment')->assertHasNoErrors()->assertSet('body', '');

        Livewire::actingAs($post->classroom->teacher)->test(Comments::class, ['post' => $post])
            ->set('body', 'Pode sim!')->call('comment');

        $this->assertSame(
            ["Professor, posso entregar em dupla?\n\n<script>alert(1)</script>", 'Pode sim!'],
            $post->comments()->orderBy('id')->pluck('body')->all(),
        );

        Livewire::actingAs($bia)->test(Comments::class, ['post' => $post])
            ->assertSee('2 comentários')->assertDontSee('Pode sim!');

        // Checked on the first render: later updates come back as JSON, where accented names are escaped.
        Livewire::actingAs($bia)->test(Comments::class, ['post' => $post, 'open' => true])
            ->assertSeeInOrder([$ana->name, 'posso entregar em dupla?', 'Professor', 'Pode sim!'])
            ->assertDontSeeHtml('<script>alert(1)</script>');
    }

    public function test_student_earns_the_post_points_once_after_reacting_and_commenting(): void
    {
        Notification::fake();
        $post = Post::factory()->create(['interaction_points' => 3]);
        $student = Enrollment::factory()->for($post->classroom)->create()->user;
        $feed = Livewire::actingAs($student)->test(Feed::class, ['classroom' => $post->classroom])
            ->assertSee('Curta e comente: +3 SenaCoins')
            ->call('react', $post->id, 'star');

        $this->assertDatabaseCount('classroom_point_entries', 0);

        Livewire::actingAs($student)->test(Comments::class, ['post' => $post])
            ->set('body', 'Entendi a explicação!')->call('comment')->assertDispatched('points-earned')
            ->set('body', 'Só mais uma coisa')->call('comment');
        $feed->call('react', $post->id, 'heart')->assertSee('+3 SenaCoins ganhos');

        $this->assertDatabaseHas('classroom_point_entries', ['classroom_id' => $post->classroom_id, 'user_id' => $student->id, 'amount' => 3]);
        $this->assertDatabaseCount('classroom_point_entries', 1);
        Notification::assertSentToTimes($student, ClassroomNotice::class, 1);
    }

    public function test_teacher_earns_no_points_on_a_post_that_pays_students(): void
    {
        $post = Post::factory()->create(['interaction_points' => 3]);
        $teacher = $post->classroom->teacher;

        Livewire::actingAs($teacher)->test(Feed::class, ['classroom' => $post->classroom])->call('react', $post->id, 'star');
        Livewire::actingAs($teacher)->test(Comments::class, ['post' => $post])->set('body', 'Comentem aqui!')->call('comment')->assertHasNoErrors();

        $this->assertDatabaseCount('classroom_point_entries', 0);
    }

    public function test_only_the_author_or_the_teacher_removes_a_comment_and_moderation_is_audited(): void
    {
        $post = Post::factory()->create();
        [$ana, $bia] = Enrollment::factory()->for($post->classroom)->count(2)->create()->pluck('user')->all();
        $own = PostComment::factory()->for($post)->for($ana)->create();
        $moderated = PostComment::factory()->for($post)->for($ana)->create(['body' => 'Comentário fora do assunto']);
        $elsewhere = PostComment::factory()->create();

        Livewire::actingAs($bia)->test(Comments::class, ['post' => $post])->call('remove', $own->id)->assertForbidden();
        Livewire::actingAs($ana)->test(Comments::class, ['post' => $post])->call('remove', $elsewhere->id)->assertNotFound();
        $this->assertDatabaseCount('post_comments', 3);

        Livewire::actingAs($ana)->test(Comments::class, ['post' => $post])->call('remove', $own->id);
        $this->assertModelMissing($own);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'post.comment_removed']);

        Livewire::actingAs($post->classroom->teacher)->test(Comments::class, ['post' => $post])->call('remove', $moderated->id);
        $this->assertModelMissing($moderated);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'post.comment_removed',
            'actor_id' => $post->classroom->teacher_id,
            'classroom_id' => $post->classroom_id,
        ]);
    }

    public function test_teacher_closes_comments_and_students_cannot_reopen_them(): void
    {
        $post = Post::factory()->create();
        $student = Enrollment::factory()->for($post->classroom)->create()->user;

        Livewire::actingAs($student)->test(Comments::class, ['post' => $post])->call('toggleLock')->assertForbidden();
        Livewire::actingAs($post->classroom->teacher)->test(Comments::class, ['post' => $post])->call('toggleLock');
        $this->assertTrue($post->refresh()->comments_locked);

        Livewire::actingAs($student)->test(Comments::class, ['post' => $post])
            ->assertSee('Fechados pelo professor')
            ->set('open', true)->assertSee('O professor fechou os comentários desta publicação.')
            ->set('body', 'Ainda quero falar')->call('comment')
            ->assertHasErrors(['body']);

        Livewire::actingAs($post->classroom->teacher)->test(Comments::class, ['post' => $post])
            ->set('body', 'Aviso final')->call('comment')->assertHasNoErrors();

        $this->assertSame(['Aviso final'], $post->comments()->pluck('body')->all());
    }

    public function test_outsiders_cannot_read_or_write_comments_and_spam_is_throttled(): void
    {
        $post = Post::factory()->create();
        $student = Enrollment::factory()->for($post->classroom)->create()->user;
        $removed = Enrollment::factory()->for($post->classroom)->removed()->create()->user;

        Livewire::actingAs(User::factory()->create())->test(Comments::class, ['post' => $post])->assertNotFound();
        Livewire::actingAs($removed)->test(Comments::class, ['post' => $post])->assertNotFound();

        $comments = Livewire::actingAs($student)->test(Comments::class, ['post' => $post]);
        foreach (range(1, 7) as $number) {
            $comments->set('body', "Comentário {$number}")->call('comment');
        }

        $comments->assertSee('Você comentou muitas vezes seguidas. Aguarde um minuto.');
        $this->assertSame(6, $post->comments()->count());
    }

    public function test_one_student_cannot_fill_a_post_and_the_teacher_can_always_answer(): void
    {
        $post = Post::factory()->create();
        $student = Enrollment::factory()->for($post->classroom)->create()->user;
        $classmate = Enrollment::factory()->for($post->classroom)->create()->user;
        PostComment::factory()->for($post)->for($student)->count(CommentOnPost::MAX_PER_AUTHOR)->create();

        Livewire::actingAs($student)->test(Comments::class, ['post' => $post])
            ->set('body', 'Mais um')->call('comment')
            ->assertSee('Você já comentou bastante nesta publicação.');
        Livewire::actingAs($classmate)->test(Comments::class, ['post' => $post])
            ->set('body', 'Minha vez')->call('comment')->assertHasNoErrors();

        PostComment::factory()->for($post)->count(CommentOnPost::MAX_PER_POST)->create();

        Livewire::actingAs($classmate)->test(Comments::class, ['post' => $post])
            ->set('body', 'De novo')->call('comment')
            ->assertSee('Esta publicação atingiu o limite de comentários.');
        Livewire::actingAs($post->classroom->teacher)->test(Comments::class, ['post' => $post])
            ->set('body', 'Respondendo a todos')->call('comment')->assertHasNoErrors();

        $this->assertSame(CommentOnPost::MAX_PER_AUTHOR, $post->comments()->where('user_id', $student->id)->count());
        $this->assertTrue($post->comments()->where('body', 'Respondendo a todos')->exists());
    }

    public function test_comments_stop_while_the_classroom_is_archived(): void
    {
        $post = Post::factory()->for(Classroom::factory()->archived())->create();
        $student = Enrollment::factory()->for($post->classroom)->create()->user;

        Livewire::actingAs($student)->test(Comments::class, ['post' => $post])
            ->set('body', 'Olá')->call('comment')->assertHasErrors(['body']);

        $this->assertDatabaseCount('post_comments', 0);
    }

    public function test_teacher_improves_the_draft_with_ai_and_can_undo(): void
    {
        config(['services.openai.key' => 'chave-de-teste']);
        Http::preventStrayRequests();
        Http::fake(['api.openai.com/*' => Http::response(['output' => [
            ['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode(['body' => "Olá, turma!\n1. Leiam o capítulo 2."])]]],
        ]])]);
        $classroom = Classroom::factory()->create();
        $student = Enrollment::factory()->for($classroom)->create()->user;

        Livewire::actingAs($classroom->teacher)->test(Feed::class, ['classroom' => $classroom])
            ->set('composing', true)
            ->call('enrichWithAi')->assertHasErrors(['body'])
            ->set('title', 'Leitura')->set('body', 'ler cap 2')
            ->call('enrichWithAi')->assertHasNoErrors()
            ->assertSet('body', "Olá, turma!\n1. Leiam o capítulo 2.")
            ->call('undoEnrich')
            ->assertSet('body', 'ler cap 2');

        Http::assertSentCount(1);
        $this->assertDatabaseCount('posts', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'classroom.ai_used', 'classroom_id' => $classroom->id]);

        Livewire::actingAs($student)->test(Feed::class, ['classroom' => $classroom])
            ->assertDontSee('Melhorar texto com IA')
            ->set('body', 'quero usar a IA')->call('enrichWithAi')->assertForbidden();

        Http::assertSentCount(1);
    }

    public function test_reflection_and_poll_award_automatic_points_only_once(): void
    {
        $classroom = Classroom::factory()->create();
        $student = Enrollment::factory()->for($classroom)->create()->user;
        $reflection = Post::factory()->for($classroom)->create(['type' => PostType::Reflection]);
        $poll = Post::factory()->for($classroom)->create(['type' => PostType::Poll, 'poll_options' => ['Sim', 'Não']]);

        $form = Livewire::actingAs($student)->test(Participation::class, ['post' => $reflection])
            ->set('liked', 'Os exemplos')->set('improve', 'Mais tempo')->set('summary', 'Aprendi links');
        $form->call('saveReflection')->set('summary', 'Aprendi links e imagens')->call('saveReflection');

        Livewire::actingAs($student)->test(Participation::class, ['post' => $poll])->call('vote', 0)->call('vote', 1);

        $entries = DB::table('classroom_point_entries')->where('user_id', $student->id)->orderBy('id')->get();
        $this->assertSame([5, 2], $entries->pluck('amount')->all());
        $this->assertNull($entries[0]->actor_id);
        $this->assertStringContainsString('Enviou a reflexão da aula', $entries[0]->reason);
    }
}
