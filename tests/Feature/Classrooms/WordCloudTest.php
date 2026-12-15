<?php

namespace Tests\Feature\Classrooms;

use App\Enums\PostType;
use App\Livewire\Classrooms\Feed;
use App\Livewire\Classrooms\Tools;
use App\Livewire\Classrooms\WordCloud;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Post;
use App\Models\User;
use App\Support\ClassroomProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class WordCloudTest extends TestCase
{
    use RefreshDatabase;

    public function test_words_of_the_class_are_grouped_without_case_or_accents_and_classmates_see_no_names(): void
    {
        $classroom = Classroom::factory()->create();
        $ana = $this->enroll($classroom, 'Ana Lima');
        $bia = $this->enroll($classroom, 'Bia Souza');
        $caio = $this->enroll($classroom, 'Caio Reis');

        Livewire::actingAs($classroom->teacher)->test(Tools::class, ['classroom' => $classroom])
            ->call('publishWordCloud')->assertHasErrors(['cloudQuestion' => 'required'])
            ->set('cloudQuestion', 'O que lembra uma página?')
            ->call('publishWordCloud')->assertHasNoErrors();

        $post = $classroom->posts()->where('type', PostType::WordCloud)->sole();
        $this->send($post, $ana, ['Navegação', ' HTML ']);
        $this->send($post, $bia, ['navegacao!', 'Navegação', 'cor'])
            ->assertSee('Você escreveu')
            ->assertSeeHtmlInOrder(['cor', 'HTML', 'Navegação', '×2'])
            ->assertSee('2 alunos responderam')
            ->assertDontSee('Ana Lima')
            ->set('showAuthors', true)->assertDontSee('Ana Lima');

        Livewire::actingAs($caio)->test(Feed::class, ['classroom' => $classroom])
            ->assertSeeInOrder(['Nuvem de palavras', 'O que lembra uma página?', 'Enviar palavras'])
            ->assertDontSee('HTML');

        Livewire::actingAs($classroom->teacher)->test(WordCloud::class, ['post' => $post])
            ->assertSee('HTML')->assertDontSee('Ana Lima')
            ->set('showAuthors', true)->assertSeeHtmlInOrder(['Navegação', 'Ana Lima, Bia Souza']);
    }

    public function test_student_changes_the_words_while_the_cloud_is_open_and_earns_points_once(): void
    {
        $classroom = Classroom::factory()->create();
        $student = $this->enroll($classroom, 'Ana Lima');
        $post = Post::factory()->for($classroom)->create(['type' => PostType::WordCloud]);

        $this->assertSame(['completed' => 0, 'total' => 1], ClassroomProgress::forStudent($student));

        $this->send($post, $student, ['rápido'])
            ->assertDispatched('activities-changed')->assertDispatched('points-earned')
            ->set('editing', true)->assertSee('Salvar mudança')
            ->set('words.0', 'devagar')->call('cancelEditing')->assertSet('words', ['rápido', '', ''])
            ->set('editing', true)->set('words.0', 'claro')->call('sendWords')
            ->assertNotDispatched('points-earned')
            ->assertSee('claro')->assertDontSee('rápido');

        $this->assertDatabaseCount('post_responses', 1);
        $this->assertSame(['completed' => 1, 'total' => 1], ClassroomProgress::forStudent($student));
        $this->assertSame([2], DB::table('classroom_point_entries')->where('user_id', $student->id)->pluck('amount')->all());
        $this->assertDatabaseHas('audit_logs', ['action' => 'post.words_sent', 'actor_id' => $student->id, 'classroom_id' => $classroom->id]);
    }

    /**
     * @param  list<string>  $words
     */
    #[TestWith([['', '  ', ''], 'Escreva pelo menos uma palavra.'])]
    #[TestWith([['uma frase grande demais para caber aqui', '', ''], 'Use até 30 caracteres em cada palavra.'])]
    public function test_student_is_told_why_the_words_were_refused(array $words, string $message): void
    {
        $classroom = Classroom::factory()->create();
        $post = Post::factory()->for($classroom)->create(['type' => PostType::WordCloud]);

        $this->send($post, $this->enroll($classroom, 'Ana Lima'), $words)->assertSee($message);

        $this->assertDatabaseEmpty('post_responses');
    }

    public function test_teacher_takes_a_word_out_and_the_activity_of_who_wrote_it_stays_done(): void
    {
        $classroom = Classroom::factory()->create();
        $student = $this->enroll($classroom, 'Ana Lima');
        $post = Post::factory()->for($classroom)->create(['type' => PostType::WordCloud]);
        $this->send($post, $student, ['Bobagem']);
        $this->send($post, $this->enroll($classroom, 'Bia Souza'), ['bobagem', 'links'])
            ->call('removeWord', md5('links'))->assertForbidden();

        Livewire::actingAs($classroom->teacher)->test(WordCloud::class, ['post' => $post])
            ->call('removeWord', md5('bobagem'))
            ->assertSee('links')->assertDontSee('bobagem', false);

        Livewire::actingAs($student)->test(WordCloud::class, ['post' => $post])
            ->assertSee('O professor tirou da nuvem o que você escreveu.')->assertSee('Enviar palavras');
        $this->assertSame(['completed' => 1, 'total' => 1], ClassroomProgress::forStudent($student));
        $this->assertDatabaseHas('audit_logs', ['action' => 'post.word_removed', 'actor_id' => $classroom->teacher_id]);
    }

    public function test_closed_cloud_shows_to_the_whole_class_and_takes_no_more_words(): void
    {
        $classroom = Classroom::factory()->create();
        $late = $this->enroll($classroom, 'Caio Reis');
        $post = Post::factory()->for($classroom)->create(['type' => PostType::WordCloud]);
        $this->send($post, $this->enroll($classroom, 'Ana Lima'), ['links'])->call('close')->assertForbidden();
        $open = Livewire::actingAs($late)->test(WordCloud::class, ['post' => $post])->set('words.0', 'cores');

        Livewire::actingAs($classroom->teacher)->test(WordCloud::class, ['post' => $post])->call('close')->assertSee('Encerrada');

        Livewire::actingAs($late);
        $open->call('sendWords')->assertSee('Esta participação está encerrada.')->assertSee('links')->assertDontSee('Enviar palavras');
        $this->assertDatabaseCount('post_responses', 1);
    }

    public function test_only_people_of_the_classroom_open_the_cloud(): void
    {
        $classroom = Classroom::factory()->create();
        $post = Post::factory()->for($classroom)->create(['type' => PostType::WordCloud]);
        $this->send($post, $this->enroll($classroom, 'Ana Lima'), ['links']);

        Livewire::actingAs(User::factory()->create())->test(WordCloud::class, ['post' => $post])->assertNotFound();
        Livewire::actingAs(User::factory()->admin()->create())->test(WordCloud::class, ['post' => $post])
            ->assertSee('links')->set('showAuthors', true)->assertDontSee('Ana Lima')->assertDontSee('Encerrar nuvem');
        Livewire::actingAs($classroom->teacher)->test(WordCloud::class, ['post' => Post::factory()->for($classroom)->create()])->assertNotFound();
    }

    private function enroll(Classroom $classroom, string $name): User
    {
        return Enrollment::factory()->for($classroom)->for(User::factory()->create(['name' => $name]))->create()->user;
    }

    /**
     * @param  list<string>  $words
     */
    private function send(Post $post, User $student, array $words): Testable
    {
        return Livewire::actingAs($student)->test(WordCloud::class, ['post' => $post])->set('words', $words)->call('sendWords');
    }
}
