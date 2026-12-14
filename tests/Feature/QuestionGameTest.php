<?php

namespace Tests\Feature;

use App\Enums\PointRule;
use App\Enums\PostType;
use App\Livewire\Classrooms\Feed;
use App\Livewire\QuestionGames\Editor;
use App\Livewire\QuestionGames\Library;
use App\Livewire\Quizzes\LiveRoom;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\LiveQuiz;
use App\Models\QuestionGame;
use App\Models\User;
use App\Notifications\ClassroomNotice;
use App\Support\ClassroomTheme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class QuestionGameTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_creates_a_themed_game_and_students_play_from_one_mural_invitation(): void
    {
        $classroom = Classroom::factory()->create();
        $host = $classroom->teacher;
        $student = Enrollment::factory()->for($classroom)->create()->user;
        $otherClassroom = Classroom::factory()->for($host, 'teacher')->create();

        Livewire::actingAs($host)->test(Editor::class, ['classroom' => $classroom])
            ->set('title', 'Missão das frações')
            ->set('topic', 'Matemática')
            ->set('intro', 'Compare as partes de um todo.')
            ->set('palette', 'custom')->set('pattern', 'waves')
            ->set('base', '#224466')->set('accent', '#FCB852')
            ->set('seconds', '20')
            ->set('questions.0.prompt', 'Qual fração representa a metade?')
            ->set('questions.0.options', ['1/2', '1/3'])
            ->set('questions.0.explanation', 'Uma de duas partes iguais.')
            ->set('questions.0.correct', 3)->call('save')->assertHasErrors(['questions.0.correct'])
            ->set('questions.0.correct', 0)->call('save')->assertHasNoErrors();

        $game = QuestionGame::query()->sole();
        $this->assertSame('#224466', $game->theme['base']);
        $this->get(route('question-games.edit', ['classroom' => $classroom, 'questionGame' => $game]))
            ->assertOk()->assertSee('Editar jogo');
        $this->get(route('question-games.edit', ['classroom' => $otherClassroom, 'questionGame' => $game]))->assertNotFound();

        Livewire::actingAs($student)->test(Library::class, ['classroom' => $classroom])->assertDontSee($game->title)
            ->call('play', $game->id, true)->assertForbidden();

        for ($attempt = 0; $attempt < 2; $attempt++) {
            Livewire::actingAs($host)->test(Library::class, ['classroom' => $classroom])
                ->call('play', $game->id, true)->assertHasNoErrors();
        }

        $room = LiveQuiz::query()->sole();
        $this->assertSame($game->id, $room->question_game_id);
        $this->assertDatabaseCount('posts', 1);
        $this->assertDatabaseHas('posts', ['live_quiz_id' => $room->id, 'type' => PostType::LiveInvitation->value]);

        $game->update(['title' => 'Outro nome para a próxima rodada']);
        Livewire::actingAs($student)->test(Feed::class, ['classroom' => $classroom])
            ->assertSee('Missão das frações')->assertSee('Entrar na partida');
        $this->actingAs(User::factory()->create())->get(route('quizzes.live', $room))->assertNotFound();

        Livewire::actingAs($student)->test(LiveRoom::class, ['liveQuiz' => $room])
            ->call('join')->assertSee('Você entrou.')->assertDontSee('Uma de duas partes iguais.');

        $this->freezeSecond();
        Livewire::actingAs($host)->test(LiveRoom::class, ['liveQuiz' => $room])
            ->assertSee('Tela cheia')->assertSee('Ligar som')->assertSee('Como entrar')
            ->assertSeeHtml('data-classroom-pattern="waves"')
            ->call('publishToMural')->assertSee('Ver publicação no mural')
            ->call('advance', 0, LiveQuiz::LOBBY)->assertSee('Prepare-se!')->assertDontSee('Qual fração representa a metade?')
            ->call('advance', 0, LiveQuiz::COUNTDOWN)->assertSee('Prepare-se!');

        Livewire::actingAs($student)->test(LiveRoom::class, ['liveQuiz' => $room])
            ->call('answer', 0, 0)->assertHasErrors(['room'])->assertSee('Aguarde o fim da contagem para responder.');
        $this->assertDatabaseCount('live_quiz_answers', 0);

        $this->travel(LiveQuiz::COUNTDOWN_SECONDS)->seconds();
        $this->assertEquals(now()->addSeconds(20), $room->refresh()->question_ends_at);

        Livewire::actingAs($student)->test(LiveRoom::class, ['liveQuiz' => $room])
            ->assertSee('Qual fração representa a metade?')->assertDontSee('Resposta correta')
            ->call('answer', 0, 0)->assertSee('Resposta registrada.');

        Livewire::actingAs($host)->test(LiveRoom::class, ['liveQuiz' => $room])
            ->call('advance', 0, LiveQuiz::QUESTION)->assertSee('Uma de duas partes iguais.')
            ->call('advance', 0, LiveQuiz::REVEAL)->assertSee('Pódio da partida');

        Livewire::actingAs($student)->test(LiveRoom::class, ['liveQuiz' => $room])
            ->assertSee('1000 pontos')->assertSee('Você ficou em 1º de 1');
        $this->assertDatabaseCount('posts', 1);
        $this->assertDatabaseCount('quiz_attempts', 0);
    }

    public function test_correct_answer_scores_1000_at_the_opening_down_to_500_at_the_end_and_a_wrong_answer_scores_zero(): void
    {
        $this->freezeSecond();
        $room = $this->gameRoom(correctOptions: [0], seconds: 20);
        $instant = $this->joinedStudent($room);
        $mistaken = $this->joinedStudent($room);
        $halfway = $this->joinedStudent($room);
        $lastMoment = $this->joinedStudent($room);
        $this->openRound($room, 0);

        $this->player($instant, $room)->call('answer', 0, 0);
        $this->player($mistaken, $room)->call('answer', 0, 1);
        $this->travel(10)->seconds();
        $this->player($halfway, $room)->call('answer', 0, 0);
        $this->travel(9999)->milliseconds();
        $this->player($lastMoment, $room)->call('answer', 0, 0);

        $this->assertSame([1000], $this->scores($room, $instant));
        $this->assertSame([0], $this->scores($room, $mistaken));
        $this->assertSame([750], $this->scores($room, $halfway));
        $this->assertSame([500], $this->scores($room, $lastMoment));
    }

    public function test_streak_bonus_grows_by_100_from_the_second_correct_answer_stops_at_500_and_restarts_after_a_miss(): void
    {
        $this->freezeSecond();
        // The first alternative is always the right one. Null lets the time of the round run out.
        $choices = [0, 0, 0, 0, 0, 0, 0, 1, 0, 0, null, 0];
        $room = $this->gameRoom(correctOptions: array_fill(0, count($choices), 0));
        $student = $this->joinedStudent($room);

        foreach ($choices as $round => $choice) {
            $this->openRound($room, $round);
            if ($choice !== null) {
                $this->player($student, $room)->call('answer', $round, $choice);
            }
        }

        $this->assertSame(
            [0 => 1000, 1 => 1100, 2 => 1200, 3 => 1300, 4 => 1400, 5 => 1500, 6 => 1500, 7 => 0, 8 => 1000, 9 => 1100, 11 => 1000],
            $this->scores($room, $student),
        );
    }

    public function test_open_question_reaches_the_browser_without_the_answer_key_or_the_result_of_the_answer(): void
    {
        $this->freezeSecond();
        $room = $this->gameRoom(correctOptions: [0, 0]);
        $student = $this->joinedStudent($room);
        $this->openRound($room, 0);

        $answered = $this->player($student, $room)->call('answer', 0, 0);

        $answered->assertSee('Resposta registrada.')
            ->assertViewHas('question', fn (array $question): bool => array_keys($question) === ['prompt', 'options'])
            ->assertViewHas('roundResult', fn (?array $result): bool => $result === null)
            ->assertViewHas('standing', fn (?array $standing): bool => $standing === null)
            ->assertSeeHtml('data-game-outcome=""')
            ->assertDontSee('Gabarito comentado.')->assertDontSee('Acertou!');
        $this->host($room)
            ->assertViewHas('question', fn (array $question): bool => array_keys($question) === ['prompt', 'options'])
            ->assertViewHas('rankings', fn (Collection $rankings): bool => $rankings->isEmpty())
            ->assertSee('1 de 1 responderam')->assertDontSee('Gabarito comentado.');
    }

    public function test_reveal_tells_the_player_the_outcome_the_points_of_the_round_the_streak_the_total_and_the_own_position(): void
    {
        $this->freezeSecond();
        $room = $this->gameRoom(correctOptions: [0, 0, 0]);
        $leader = $this->joinedStudent($room);
        $chaser = $this->joinedStudent($room);

        $this->openRound($room, 0);
        $this->player($leader, $room)->call('answer', 0, 0);
        $this->travel(10)->seconds();
        $this->player($chaser, $room)->call('answer', 0, 0);
        $this->host($room)->call('advance', 0, LiveQuiz::QUESTION);

        $this->player($leader, $room)->assertSee('Acertou!')->assertSee('+1000')
            ->assertSee('Total: 1000 pontos')->assertSee('Você está em 1º de 2')->assertSeeHtml('data-game-outcome="correct"');
        $this->player($chaser, $room)->assertSee('+750')->assertSee('Você está em 2º de 2');

        $this->openRound($room, 1);
        $this->player($leader, $room)->call('answer', 1, 0);
        $this->player($chaser, $room)->call('answer', 1, 1);
        $this->host($room)->call('advance', 1, LiveQuiz::QUESTION);

        $this->player($leader, $room)->assertSee('+1100')->assertSee('Inclui +100 de bônus pela sequência.')
            ->assertSee('Sequência de 2 acertos')->assertSee('Total: 2100 pontos');
        $this->player($chaser, $room)->assertSee('Não foi dessa vez')->assertSee('+0')->assertSee('Total: 750 pontos');

        $this->openRound($room, 2);
        $this->travel(30)->seconds();

        $this->player($leader, $room)->assertSee('Tempo esgotado')->assertSee('+0')
            ->assertSee('Total: 2100 pontos')->assertSeeHtml('data-game-outcome="timeout"');
    }

    public function test_names_and_scores_of_classmates_reach_only_the_host_screen(): void
    {
        $this->freezeSecond();
        $room = $this->gameRoom(correctOptions: [0, 0]);
        $student = $this->joinedStudent($room, 'Zuleica Quaresma');
        $this->joinedStudent($room, 'Wolney Xavier');
        $onlyOwnData = fn (Testable $screen): Testable => $screen->assertDontSee('Wolney')
            ->assertViewHas('lobbyPlayers', fn (Collection $players): bool => $players->isEmpty())
            ->assertViewHas('rankings', fn (Collection $rankings): bool => $rankings->isEmpty());

        $this->host($room)->assertSee('Zuleica Q.')->assertSee('Wolney X.')->assertDontSee('Quaresma');
        $onlyOwnData($this->player($student, $room));

        $this->openRound($room, 0);
        $this->player($student, $room)->call('answer', 0, 0);
        $this->host($room)->call('advance', 0, LiveQuiz::QUESTION)
            ->assertSee('Placar')->assertSee('Zuleica Q.')->assertSee('Wolney X.');
        $onlyOwnData($this->player($student, $room)->assertSee('Você está em 1º de 2'));

        $this->host($room)->call('finish')->assertSee('Pódio da partida')->assertSee('Zuleica Q.')->assertSee('Wolney X.');
        $onlyOwnData($this->player($student, $room)->assertSee('Você ficou em 1º de 2'));
    }

    public function test_finished_game_credits_shop_points_once_for_taking_part_and_for_the_final_rank(): void
    {
        $this->freezeSecond();
        $room = $this->gameRoom(correctOptions: [0], seconds: 20);
        $winner = $this->joinedStudent($room);
        $tiedWinner = $this->joinedStudent($room);
        $third = $this->joinedStudent($room);
        $mistaken = $this->joinedStudent($room);
        $idle = $this->joinedStudent($room);
        $this->openRound($room, 0);
        $this->player($winner, $room)->call('answer', 0, 0);
        $this->player($tiedWinner, $room)->call('answer', 0, 0);
        $this->player($mistaken, $room)->call('answer', 0, 1);
        $this->travel(10)->seconds();
        $this->player($third, $room)->call('answer', 0, 0);

        $this->host($room)->call('finish')->assertHasNoErrors();
        $this->host($room)->call('finish')->assertHasNoErrors();

        // Defaults: 5 for playing, 15 for first place, 10 for second, 5 for third. Tied winners leave no second place.
        $this->assertSame(20, $this->shopPoints($winner));
        $this->assertSame(20, $this->shopPoints($tiedWinner));
        $this->assertSame(10, $this->shopPoints($third));
        $this->assertSame(5, $this->shopPoints($mistaken));
        $this->assertSame(0, $this->shopPoints($idle));
        $this->assertDatabaseCount('classroom_point_entries', 7);
        $this->player($winner, $room)->assertSee('+20 SenaCoins na loja da turma');
    }

    public function test_finished_game_credits_nothing_when_the_classroom_rules_are_set_to_zero(): void
    {
        $this->freezeSecond();
        $room = $this->gameRoom(correctOptions: [0]);
        $room->classroom->forceFill(['point_rules' => [
            PointRule::LivePlayed->value => 0,
            PointRule::LiveFirst->value => 0,
            PointRule::LiveSecond->value => 0,
            PointRule::LiveThird->value => 0,
        ]])->save();
        $student = $this->joinedStudent($room);
        $this->openRound($room, 0);
        $this->player($student, $room)->call('answer', 0, 0);

        $this->host($room)->call('finish')->assertHasNoErrors();

        $this->assertDatabaseCount('classroom_point_entries', 0);
        $this->player($student, $room)->assertSee('1000 pontos')->assertDontSee('na loja da turma');
    }

    public function test_teacher_sets_the_points_of_a_game_and_each_new_room_keeps_them(): void
    {
        $classroom = Classroom::factory()->create();

        Livewire::actingAs($classroom->teacher)->test(Editor::class, ['classroom' => $classroom])
            ->assertSet('pointPlayed', '5')->assertSet('pointFirst', '15')
            ->set('title', 'Revisão relâmpago')
            ->set('questions.0.prompt', 'Quanto é 2 + 2?')->set('questions.0.options', ['4', '5'])->set('questions.0.correct', 0)
            ->set('pointPlayed', '3')->set('pointFirst', '30')->set('pointSecond', '20')->set('pointThird', '1001')
            ->call('save')->assertHasErrors(['pointThird' => 'between'])
            ->set('pointThird', '10')->set('pointsTiming', 'later')->call('save')->assertHasNoErrors();

        $game = QuestionGame::query()->sole();
        Livewire::actingAs($classroom->teacher)->test(Library::class, ['classroom' => $classroom])->call('play', $game->id, false);

        // MySQL stores JSON with its keys in its own order, so the arrays are compared by key and value.
        $expected = ['played' => 3, 'first' => 30, 'second' => 20, 'third' => 10, 'timing' => 'later'];
        $this->assertEquals($expected, $game->refresh()->point_settings);
        $this->assertEquals($expected, LiveQuiz::query()->sole()->point_settings);
    }

    public function test_game_that_pays_later_credits_the_players_only_when_the_teacher_releases(): void
    {
        Notification::fake();
        $this->freezeSecond();
        $room = $this->gameRoom(correctOptions: [0]);
        $room->update(['point_settings' => ['played' => 2, 'first' => 8, 'second' => 6, 'third' => 4, 'timing' => 'later']]);
        $winner = $this->joinedStudent($room);
        $mistaken = $this->joinedStudent($room);
        $this->openRound($room, 0);
        $this->player($winner, $room)->call('answer', 0, 0);
        $this->player($mistaken, $room)->call('answer', 0, 1);

        $this->host($room)->call('finish')->assertSee('Dar os SenaCoins da partida');

        $this->assertDatabaseCount('classroom_point_entries', 0);
        $this->player($winner, $room)->assertSee('+10 SenaCoins na loja da turma quando o professor liberar')
            ->call('releasePoints')->assertForbidden();

        $this->host($room)->call('releasePoints')->call('releasePoints')->assertSee('Já entregues a quem jogou.');

        // A wrong answer scores nothing, so the second player gets only the 2 for taking part.
        $this->assertSame(10, $this->shopPoints($winner));
        $this->assertSame(2, $this->shopPoints($mistaken));
        $this->assertDatabaseCount('classroom_point_entries', 3);
        Notification::assertSentToTimes($winner, ClassroomNotice::class, 1);
        $this->assertDatabaseHas('audit_logs', ['action' => 'live_quiz.points_released']);
    }

    public function test_players_see_the_answer_key_only_after_the_teacher_shows_it(): void
    {
        Notification::fake();
        $this->freezeSecond();
        $room = $this->gameRoom(correctOptions: [1]);
        $student = $this->joinedStudent($room);
        $this->openRound($room, 0);
        $this->player($student, $room)->call('answer', 0, 0);
        $this->host($room)->call('finish');

        $this->player($student, $room)
            ->assertSee('Voltar para a turma')->assertSee('O professor ainda não mostrou o gabarito.')->assertDontSee('Gabarito comentado.')
            ->call('publishAnswers')->assertForbidden();
        $this->host($room)->assertSee('Gabarito comentado.')->assertSee('0 de 1 acertaram')
            ->call('publishAnswers')->assertSee('Liberado para a turma');

        $this->player($student, $room)->assertSee('Gabarito comentado.')->assertSee('Sua resposta');
        Notification::assertSentTo($student, ClassroomNotice::class, fn (ClassroomNotice $notice): bool => $notice->title === 'Gabarito liberado');
    }

    public function test_teacher_finishes_the_open_match_from_the_library_and_reads_its_answers_there(): void
    {
        $classroom = Classroom::factory()->create();
        $game = $this->savedGame($classroom);

        Livewire::actingAs($classroom->teacher)->test(Library::class, ['classroom' => $classroom])
            ->assertSee('Nenhuma ainda.')
            ->call('play', $game->id, false);
        $room = LiveQuiz::query()->sole();
        $this->joinedStudent($room, 'Ana Lima');

        Livewire::actingAs($classroom->teacher)->test(Library::class, ['classroom' => $classroom])
            ->assertSee('Partida aberta agora')
            ->assertSee('Finalizar partida')
            ->assertDontSee('Publicar e abrir')
            ->call('finish', $room->id)
            ->assertDispatched('toast', message: 'Partida finalizada. O pódio e as respostas ficam em Ver respostas.')
            ->assertDontSee('Partida aberta agora')
            ->assertSee('Publicar e abrir')
            ->assertSeeInOrder(['Partidas finalizadas', '1 jogador', 'Ver respostas'])
            ->assertSeeHtml('href="'.route('quizzes.live', $room).'"');

        $this->assertSame(LiveQuiz::FINISHED, $room->refresh()->phase);
        $this->assertDatabaseHas('audit_logs', ['action' => 'live_quiz.finished', 'classroom_id' => $classroom->id]);
        $this->actingAs($classroom->teacher)->get(route('quizzes.live', $room))->assertOk()->assertSee('Pódio da partida');
    }

    public function test_library_lists_the_three_latest_finished_matches_of_each_game(): void
    {
        $classroom = Classroom::factory()->create();
        $game = $this->savedGame($classroom);
        $rooms = LiveQuiz::factory()->count(4)->for($classroom)
            ->create(['question_game_id' => $game->id, 'phase' => LiveQuiz::FINISHED]);
        LiveQuiz::factory()->for($classroom)->create(['question_game_id' => $game->id]);

        Livewire::actingAs($classroom->teacher)->test(Library::class, ['classroom' => $classroom])
            ->assertSeeHtml('href="'.route('quizzes.live', $rooms[3]).'"')
            ->assertSeeHtml('href="'.route('quizzes.live', $rooms[1]).'"')
            ->assertDontSeeHtml('href="'.route('quizzes.live', $rooms[0]).'"')
            ->assertSee('Mostrando as 3 mais recentes de 4.');
    }

    public function test_only_the_teacher_of_the_classroom_finishes_its_match(): void
    {
        $room = $this->gameRoom([0]);
        $student = $this->joinedStudent($room);
        $otherClassroom = Classroom::factory()->create();

        Livewire::actingAs($student)->test(Library::class, ['classroom' => $room->classroom])
            ->call('finish', $room->id)->assertForbidden();
        Livewire::actingAs($otherClassroom->teacher)->test(Library::class, ['classroom' => $otherClassroom])
            ->call('finish', $room->id)->assertNotFound();

        $this->assertSame(LiveQuiz::LOBBY, $room->refresh()->phase);
    }

    /** A game saved in the classroom library, with one question. */
    private function savedGame(Classroom $classroom): QuestionGame
    {
        return QuestionGame::query()->create([
            'classroom_id' => $classroom->id,
            'title' => 'Revisão relâmpago',
            'seconds_per_question' => 20,
            'theme' => ClassroomTheme::resolve('orbit'),
            'questions' => [[
                'prompt' => 'Qual é a alternativa certa?',
                'options' => ['Primeira', 'Segunda'],
                'correct' => 0,
                'explanation' => 'Gabarito comentado.',
            ]],
        ]);
    }

    /**
     * A Se Pergunta room in the lobby, with two alternatives per question.     *
     *
     * @param  list<int>  $correctOptions  Right alternative of each question, in order.
     */
    private function gameRoom(array $correctOptions, int $seconds = 20): LiveQuiz
    {
        return LiveQuiz::factory()->create([
            'game_settings' => ['theme' => ClassroomTheme::resolve('orbit'), 'topic' => null, 'intro' => null],
            'seconds_per_question' => $seconds,
            'questions' => array_map(fn (int $correct): array => [
                'prompt' => 'Qual é a alternativa certa?',
                'options' => ['Primeira', 'Segunda'],
                'correct' => $correct,
                'explanation' => 'Gabarito comentado.',
            ], $correctOptions),
        ]);
    }

    /** A student of the classroom who already entered the room. */
    private function joinedStudent(LiveQuiz $room, ?string $name = null): User
    {
        $student = Enrollment::factory()->for($room->classroom)
            ->for(User::factory()->state($name === null ? [] : ['name' => $name]))->create()->user;
        $this->player($student, $room)->call('join');

        return $student;
    }

    /** The host opens the round and the countdown runs out, so the question accepts answers. */
    private function openRound(LiveQuiz $room, int $round): void
    {
        if ($round === 0) {
            $this->host($room)->call('advance', 0, LiveQuiz::LOBBY);
        } else {
            $this->host($room)->call('advance', $round - 1, LiveQuiz::QUESTION)->call('advance', $round - 1, LiveQuiz::REVEAL);
        }

        $this->travel(LiveQuiz::COUNTDOWN_SECONDS)->seconds();
    }

    private function host(LiveQuiz $room): Testable
    {
        return Livewire::actingAs($room->classroom->teacher)->test(LiveRoom::class, ['liveQuiz' => $room]);
    }

    private function player(User $student, LiveQuiz $room): Testable
    {
        return Livewire::actingAs($student)->test(LiveRoom::class, ['liveQuiz' => $room]);
    }

    /** @return array<int, int> Score of each answer of the player, keyed by round. */
    private function scores(LiveQuiz $room, User $student): array
    {
        return DB::table('live_quiz_answers')->where('live_quiz_id', $room->id)->where('user_id', $student->id)
            ->orderBy('question_index')->pluck('score', 'question_index')->map(fn (mixed $score): int => (int) $score)->all();
    }

    private function shopPoints(User $student): int
    {
        return (int) DB::table('classroom_point_entries')->where('user_id', $student->id)->sum('amount');
    }
}
