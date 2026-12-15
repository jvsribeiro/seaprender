<?php

namespace Tests\Feature\Classrooms;

use App\Enums\PostType;
use App\Livewire\Classrooms\Feed;
use App\Livewire\Classrooms\ReviewCards;
use App\Livewire\Classrooms\ReviewCardsEditor;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Post;
use App\Models\User;
use App\Support\ClassroomProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ReviewCardsTest extends TestCase
{
    use RefreshDatabase;

    private const DECK = [
        ['front' => 'O que faz a tag a?', 'back' => 'Cria um link.'],
        ['front' => 'O que guarda o href?', 'back' => 'O destino do link.'],
        ['front' => 'O que faz a tag img?', 'back' => 'Mostra uma imagem.'],
    ];

    public function test_teacher_publishes_a_deck_without_the_rows_left_blank(): void
    {
        $classroom = Classroom::factory()->create();

        Livewire::actingAs($classroom->teacher)->test(ReviewCardsEditor::class, ['classroom' => $classroom])
            ->assertCount('cards', 3)
            ->set('deckTitle', 'Revisão de HTML')
            ->set('cards.0', ['front' => ' O que faz a tag a? ', 'back' => 'Cria um link.'])
            ->set('cards.2', ['front' => 'O que guarda o href?', 'back' => 'O destino do link.'])
            ->call('addCard')->assertCount('cards', 4)
            ->call('removeCard', 1)->assertCount('cards', 3)
            ->call('publish')->assertHasNoErrors()
            ->assertRedirect(route('classrooms.show', $classroom));

        $post = Post::sole();
        $this->assertSame([PostType::ReviewCards, 'Revisão de HTML', true], [$post->type, $post->title, $post->counts_as_activity]);
        $this->assertSame(array_slice(self::DECK, 0, 2), $post->cards);

        Livewire::actingAs($this->enroll($classroom, 'Ana Lima'))->test(Feed::class, ['classroom' => $classroom])
            ->assertSeeInOrder(['Cartões de revisão', 'Revisão de HTML', '2 cartões', 'Começar']);
    }

    /**
     * @param  list<array{front: string, back: string}>  $cards
     */
    #[TestWith([[['front' => 'O que é CSS?', 'back' => '']], 'cards.0.back', 'Escreva o verso deste cartão.'])]
    #[TestWith([[['front' => '', 'back' => 'A cor do texto.']], 'cards.0.front', 'Escreva a frente deste cartão.'])]
    #[TestWith([[['front' => 'O que é CSS?', 'back' => 'O estilo da página.'], ['front' => ' ', 'back' => '']], 'cards', 'Escreva pelo menos 2 cartões, com frente e verso.'])]
    public function test_teacher_is_told_what_is_missing_in_the_deck(array $cards, string $field, string $message): void
    {
        $classroom = Classroom::factory()->create();

        Livewire::actingAs($classroom->teacher)->test(ReviewCardsEditor::class, ['classroom' => $classroom])
            ->set('deckTitle', 'Revisão')->set('cards', $cards)
            ->call('publish')->assertHasErrors($field)->assertSee($message);

        $this->assertDatabaseEmpty('posts');
    }

    public function test_teacher_sees_who_finished_and_which_cards_the_class_wants_to_see_again(): void
    {
        $classroom = Classroom::factory()->create();
        $ana = $this->enroll($classroom, 'Ana Lima');
        $bia = $this->enroll($classroom, 'Bia Souza');
        $post = $this->deck($classroom);

        $this->assertSame(['completed' => 0, 'total' => 1], ClassroomProgress::forStudent($ana));

        Livewire::actingAs($ana)->test(ReviewCards::class, ['post' => $post])
            ->call('finish', [2, 1])->assertSee('Na última vez, separou 2 cartões para rever.')
            ->assertDispatched('activities-changed')->assertDispatched('points-earned')
            ->assertDontSee('O que a turma mais quer rever');
        Livewire::actingAs($bia)->test(ReviewCards::class, ['post' => $post])
            ->call('finish', [2, 2, 99, -1, 'x', [0]])->assertSee('separou 1 cartão para rever')
            ->set('showStudents', true)->assertDontSee('Ana Lima');

        Livewire::actingAs($classroom->teacher)->test(ReviewCards::class, ['post' => $post])
            ->assertSee('2 alunos terminaram.')->assertDontSee('Ana Lima')
            ->assertSeeInOrder(['O que a turma mais quer rever', 'O que faz a tag img?', '2 alunos', 'O que guarda o href?', '1 aluno'])
            ->set('showStudents', true)
            ->assertSeeHtmlInOrder(['Ana Lima', 'quer rever 2 de 3', 'Bia Souza', 'quer rever 1 de 3']);

        $this->assertSame(['completed' => 1, 'total' => 1], ClassroomProgress::forStudent($ana));
        $this->assertDatabaseHas('audit_logs', ['action' => 'post.cards_reviewed', 'actor_id' => $ana->id]);
    }

    public function test_new_round_replaces_the_last_one_and_the_points_come_once(): void
    {
        $classroom = Classroom::factory()->create();
        $ana = $this->enroll($classroom, 'Ana Lima');
        $post = $this->deck($classroom);

        Livewire::actingAs($ana)->test(ReviewCards::class, ['post' => $post])
            ->call('finish', [0, 1, 2])
            ->call('finish', [])->assertNotDispatched('points-earned')->assertNotDispatched('activities-changed')
            ->assertSee('Você terminou e já sabe todos os cartões.');

        $this->assertDatabaseCount('post_responses', 1);
        $this->assertSame([5], DB::table('classroom_point_entries')->where('user_id', $ana->id)->pluck('amount')->all());
        Livewire::actingAs($classroom->teacher)->test(ReviewCards::class, ['post' => $post])
            ->assertSee('1 aluno terminou.')->assertDontSee('O que a turma mais quer rever');
    }

    public function test_deck_of_an_archived_class_is_only_for_practice(): void
    {
        $classroom = Classroom::factory()->archived()->create();
        $ana = $this->enroll($classroom, 'Ana Lima');
        $post = $this->deck($classroom);

        Livewire::actingAs($ana)->test(ReviewCards::class, ['post' => $post])
            ->assertSee('Começar')->assertSeeHtml('data-recorded="false"')
            ->call('finish', [])->assertSee('Esta participação está encerrada.');
        $this->assertDatabaseEmpty('post_responses');
    }

    public function test_only_students_of_the_class_finish_the_deck_and_only_its_teacher_writes_one(): void
    {
        $classroom = Classroom::factory()->create();
        $post = $this->deck($classroom);

        Livewire::actingAs($classroom->teacher)->test(ReviewCards::class, ['post' => $post])
            ->assertSeeHtml('data-recorded="false"')->call('finish', [])->assertForbidden();
        Livewire::actingAs(User::factory()->create())->test(ReviewCards::class, ['post' => $post])->assertNotFound();
        Livewire::actingAs($this->enroll($classroom, 'Ana Lima'))->test(ReviewCardsEditor::class, ['classroom' => $classroom])->assertForbidden();

        $this->assertDatabaseEmpty('post_responses');
    }

    private function enroll(Classroom $classroom, string $name): User
    {
        return Enrollment::factory()->for($classroom)->for(User::factory()->create(['name' => $name]))->create()->user;
    }

    private function deck(Classroom $classroom): Post
    {
        return Post::factory()->for($classroom)->create(['type' => PostType::ReviewCards, 'cards' => self::DECK]);
    }
}
