<?php

namespace Tests\Feature\Classrooms;

use App\Actions\Classrooms\AwardAutomaticPoints;
use App\Actions\Classrooms\ManageRewards;
use App\Enums\PostType;
use App\Livewire\Classrooms\Progress;
use App\Livewire\Classrooms\StudentActivity;
use App\Models\AuditLog;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\LiveQuiz;
use App\Models\Post;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Support\ClassroomProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class ProgressTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_checklist_separates_pending_from_done_for_quizzes_reflections_and_polls(): void
    {
        $this->travelTo('2026-03-10 09:00:00');

        $classroom = Classroom::factory()->create();
        $student = $this->enroll($classroom, 'Ana Lima');
        $answeredQuiz = Quiz::factory()->for($classroom)->published()->create(['title' => 'Quiz de HTML']);
        $pendingQuiz = Quiz::factory()->for($classroom)->published()->create(['title' => 'Quiz de CSS']);
        Quiz::factory()->for($classroom)->create(['title' => 'Quiz em rascunho']);
        $answeredReflection = Post::factory()->for($classroom)->create(['type' => PostType::Reflection, 'title' => 'Fechamento da aula']);
        $pendingReflection = Post::factory()->for($classroom)->create(['type' => PostType::Reflection, 'title' => 'Reflexão da semana']);
        $answeredPoll = $this->poll($classroom, 'Votação do passeio');
        $pendingPoll = $this->poll($classroom, 'Votação do tema');
        Post::factory()->for($classroom)->create(['title' => 'Aviso de prova']);

        QuizAttempt::create(['user_id' => $student->id, 'quiz_id' => $answeredQuiz->id, 'score' => 3, 'total' => 4, 'answers' => []]);
        $this->respond($answeredReflection, $student);
        $this->respond($answeredPoll, $student);

        Livewire::actingAs($student)->test(Progress::class, ['classroom' => $classroom])
            ->assertViewHas('checklist', fn (array $checklist) => $checklist['total'] === 6
                && $checklist['pending']->pluck('title')->sort()->values()->all() === ['Quiz de CSS', 'Reflexão da semana', 'Votação do tema']
                && $checklist['done']->pluck('title')->sort()->values()->all() === ['Fechamento da aula', 'Quiz de HTML', 'Votação do passeio']
                && $checklist['missed']->isEmpty())
            ->assertSeeInOrder(['O que falta fazer', 'Quiz de CSS', 'Já feito', 'Quiz de HTML', 'Feito em', '10/03/2026', '3 de 4 acertos'])
            ->assertSeeHtml('href="'.route('quizzes.show', $pendingQuiz->id).'"')
            ->assertSeeHtml('href="'.route('classrooms.show', $classroom).'#post-'.$pendingReflection->id.'"')
            ->assertSeeHtml('href="'.route('classrooms.show', $classroom).'#post-'.$pendingPoll->id.'"')
            ->assertDontSee('Quiz em rascunho')
            ->assertDontSee('Aviso de prova');
    }

    public function test_closed_activity_without_answer_is_not_offered_to_the_student(): void
    {
        $classroom = Classroom::factory()->create();
        $student = $this->enroll($classroom, 'Ana Lima');
        $closed = Post::factory()->for($classroom)->create(['type' => PostType::Reflection, 'title' => 'Reflexão encerrada', 'closed_at' => now()]);

        Livewire::actingAs($student)->test(Progress::class, ['classroom' => $classroom])
            ->assertViewHas('checklist', fn (array $checklist) => $checklist['pending']->isEmpty()
                && $checklist['missed']->pluck('title')->all() === ['Reflexão encerrada'])
            ->assertSeeInOrder(['Encerradas sem a sua resposta', 'Reflexão encerrada'])
            ->assertDontSeeHtml('#post-'.$closed->id);
    }

    public function test_student_finds_own_summaries_points_and_live_games(): void
    {
        $classroom = Classroom::factory()->create();
        $student = $this->enroll($classroom, 'Ana Lima');
        $classmate = $this->enroll($classroom, 'Bia Souza');
        $reflection = Post::factory()->for($classroom)->create(['type' => PostType::Reflection, 'title' => 'Fechamento da aula']);
        $game = LiveQuiz::factory()->for($classroom)->create(['title' => 'Jogo de revisão', 'phase' => LiveQuiz::FINISHED]);

        DB::table('post_responses')->insert([
            ['post_id' => $reflection->id, 'user_id' => $student->id, 'summary' => 'Aprendi a criar links.', 'created_at' => now(), 'updated_at' => now()],
            ['post_id' => $reflection->id, 'user_id' => $classmate->id, 'summary' => 'Resumo reservado da colega.', 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('live_quiz_players')->insert(['live_quiz_id' => $game->id, 'user_id' => $student->id]);
        DB::table('live_quiz_answers')->insert(['live_quiz_id' => $game->id, 'user_id' => $student->id, 'question_index' => 0, 'choice' => 1, 'score' => 100]);
        DB::table('classroom_point_entries')->insert([
            ['classroom_id' => $classroom->id, 'user_id' => $student->id, 'amount' => 30, 'reason' => 'Participou da aula'],
            ['classroom_id' => $classroom->id, 'user_id' => $classmate->id, 'amount' => 70, 'reason' => 'Participou da aula'],
        ]);

        Livewire::actingAs($student)->test(Progress::class, ['classroom' => $classroom])
            ->assertViewHas('balance', 30)
            ->assertSeeInOrder(['Meus resumos', 'Fechamento da aula', 'Aprendi a criar links.'])
            ->assertSeeInOrder(['Partidas ao vivo recentes', 'Jogo de revisão', '100 pontos na partida'])
            ->assertDontSee('Resumo reservado da colega.');
    }

    public function test_student_never_sees_the_progress_of_classmates(): void
    {
        $classroom = Classroom::factory()->create();
        $student = $this->enroll($classroom, 'Ana Lima');
        $classmate = $this->enroll($classroom, 'Colega Reservado');
        $quiz = Quiz::factory()->for($classroom)->published()->create();
        QuizAttempt::create(['user_id' => $classmate->id, 'quiz_id' => $quiz->id, 'score' => 9, 'total' => 10, 'answers' => []]);

        Livewire::actingAs($student)->test(Progress::class, ['classroom' => $classroom])
            ->assertSee('Meu progresso')
            ->assertDontSee('Colega Reservado')
            ->assertDontSee('9 de 10 acertos')
            ->set('student', (string) $classmate->id)
            ->assertDontSee('Colega Reservado')
            ->assertDontSee('9 de 10 acertos')
            ->call('showStudent', $classmate->id)
            ->assertForbidden();

        Livewire::actingAs($student)->test(StudentActivity::class, ['classroom' => $classroom, 'studentId' => $classmate->id])
            ->assertForbidden();
    }

    public function test_progress_does_not_exist_for_who_is_outside_the_classroom(): void
    {
        $classroom = Classroom::factory()->create();
        $student = $this->enroll($classroom, 'Ana Lima');
        $otherTeacher = Classroom::factory()->create()->teacher;
        $waiting = Enrollment::factory()->for($classroom)->pending()->create()->user;

        Livewire::actingAs($otherTeacher)->test(Progress::class, ['classroom' => $classroom])->assertNotFound();
        Livewire::actingAs($otherTeacher)->test(StudentActivity::class, ['classroom' => $classroom, 'studentId' => $student->id])->assertNotFound();
        Livewire::actingAs($waiting)->test(Progress::class, ['classroom' => $classroom])->assertNotFound();
    }

    public function test_teacher_sees_the_summary_and_the_situation_of_each_student(): void
    {
        $classroom = $this->classroomWithFourStudents();
        Enrollment::factory()->for($classroom)->pending()->for(User::factory()->state(['name' => 'Eva Aguardando']))->create();

        Livewire::actingAs($classroom->teacher)->test(Progress::class, ['classroom' => $classroom])
            ->assertViewHas('total', 2)
            ->assertViewHas('summary', ['students' => 4, 'average' => 38, 'pending' => 3, 'unopened' => 1])
            ->assertSee('38%')
            ->assertSeeInOrder([
                'Ana Lima', '2 de 2 participações concluídas', 'Em dia',
                'Bia Souza', '1 de 2 participações concluídas', 'Com pendências',
                'Caio Reis', '0 de 2 participações concluídas', 'Ainda não começou',
                'Davi Nunes', 'Nunca acessou', '0 de 2 participações concluídas', 'Ainda não começou',
            ])
            ->assertDontSee('Eva Aguardando');
    }

    public function test_teacher_filters_students_by_situation_and_name(): void
    {
        $classroom = $this->classroomWithFourStudents();

        Livewire::actingAs($classroom->teacher)->test(Progress::class, ['classroom' => $classroom])
            ->set('filter', 'pendentes')
            ->assertSee(['Bia Souza', 'Caio Reis', 'Davi Nunes'])
            ->assertDontSee('Ana Lima')
            ->set('filter', 'em-dia')
            ->assertSee('Ana Lima')
            ->assertDontSee(['Bia Souza', 'Caio Reis', 'Davi Nunes'])
            ->set('filter', 'sem-acesso')
            ->assertSee('Davi Nunes')
            ->assertDontSee(['Ana Lima', 'Bia Souza', 'Caio Reis'])
            ->set('filter', 'todos')
            ->set('search', 'bía')
            ->assertSee('Bia Souza')
            ->assertDontSee(['Ana Lima', 'Caio Reis', 'Davi Nunes'])
            ->set('search', 'ninguém com este nome')
            ->assertSee('Nenhum aluno nesta seleção');
    }

    public function test_teacher_opens_the_detail_of_a_student(): void
    {
        $this->travelTo('2026-03-10 09:00:00');

        $classroom = Classroom::factory()->create();
        $student = $this->enroll($classroom, 'Ana Lima', ['last_seen_at' => now()]);
        $answeredQuiz = Quiz::factory()->for($classroom)->published()->create(['title' => 'Quiz de HTML']);
        Quiz::factory()->for($classroom)->published()->create(['title' => 'Quiz de CSS']);
        $post = Post::factory()->for($classroom)->create();
        Post::factory()->for($classroom)->create();
        $game = LiveQuiz::factory()->for($classroom)->create(['title' => 'Jogo de revisão', 'phase' => LiveQuiz::FINISHED]);

        QuizAttempt::create(['user_id' => $student->id, 'quiz_id' => $answeredQuiz->id, 'score' => 3, 'total' => 4, 'answers' => []]);
        DB::table('post_views')->insert(['post_id' => $post->id, 'user_id' => $student->id]);
        DB::table('live_quiz_players')->insert(['live_quiz_id' => $game->id, 'user_id' => $student->id]);
        DB::table('live_quiz_answers')->insert(['live_quiz_id' => $game->id, 'user_id' => $student->id, 'question_index' => 0, 'choice' => 1, 'score' => 100]);
        DB::table('classroom_point_entries')->insert([
            ['classroom_id' => $classroom->id, 'user_id' => $student->id, 'amount' => 20, 'reason' => 'Participou da aula'],
            ['classroom_id' => $classroom->id, 'user_id' => $student->id, 'amount' => -5, 'reason' => 'Resgate de brinde'],
        ]);
        AuditLog::create(['actor_id' => $student->id, 'classroom_id' => $classroom->id, 'action' => 'post.downloaded', 'metadata' => ['title' => 'Apostila de HTML']]);

        Livewire::actingAs($classroom->teacher)->test(Progress::class, ['classroom' => $classroom])
            ->call('showStudent', $student->id)
            ->assertSet('student', (string) $student->id)
            ->assertSee('Voltar para a lista de alunos')
            ->assertDontSee('Alunos com pendências')
            ->call('closeStudent')
            ->assertSet('student', '')
            ->assertSee('Alunos com pendências');

        Livewire::actingAs($classroom->teacher)->test(StudentActivity::class, ['classroom' => $classroom, 'studentId' => $student->id])
            ->assertViewHas('muralSeen', 1)
            ->assertViewHas('muralTotal', 2)
            ->assertViewHas('points', fn (array $points): bool => $points['earned'] === 20 && $points['balance'] === 15)
            ->assertSeeInOrder(['Ana Lima', 'Atividades feitas', 'Publicações do mural abertas', 'SenaCoins ganhos', 'Saldo na lojinha'])
            ->assertSeeInOrder(['Atividades da turma', 'Quiz de CSS', 'Pendente', 'Quiz de HTML', '3 de 4 acertos', 'Feito', '10/03/2026'])
            ->assertSeeInOrder(['Partidas ao vivo', 'Jogo de revisão', '100 pontos na partida'])
            ->assertSeeInOrder(['O que fez por último', 'Baixou um arquivo', 'Apostila de HTML']);

        $this->actingAs($classroom->teacher)
            ->get(route('classrooms.show', [$classroom, 'aba' => 'progresso', 'aluno' => $student->id]))
            ->assertOk()
            ->assertSeeInOrder(['Voltar para a lista de alunos', 'Atividades da turma', 'Quiz de CSS', 'Pendente']);
    }

    public function test_page_moves_to_the_student_that_opened_and_back_to_their_line(): void
    {
        $enrollment = Enrollment::factory()->create();

        Livewire::actingAs($enrollment->classroom->teacher)->test(Progress::class, ['classroom' => $enrollment->classroom])
            ->call('showStudent', $enrollment->user_id)
            ->assertDispatched('focus-on', id: 'desempenho-do-aluno', scroll: true)->assertSeeHtml('id="desempenho-do-aluno"')
            ->call('closeStudent')
            ->assertDispatched('focus-on', id: "aluno-{$enrollment->user_id}", scroll: true)->assertSeeHtml("id=\"aluno-{$enrollment->user_id}\"");
    }

    public function test_teacher_sees_where_the_senacoins_of_a_student_came_from(): void
    {
        $classroom = Classroom::factory()->create(['shop_open' => true]);
        $teacher = $classroom->teacher;
        $student = Enrollment::factory()->for($classroom)->create()->user;
        $otherClassroom = Enrollment::factory()->for($student)->create()->classroom;
        $rewards = app(ManageRewards::class);
        app(AwardAutomaticPoints::class)->grant($classroom, $student->id, 10, 'quiz:1', 'Quiz · Quiz de HTML · 2 de 3 acertos', notify: false);
        $rewards->award($teacher, $classroom, $student->id, 40, 'Ajudou a turma', (string) Str::uuid());
        $rewards->create($teacher, $classroom, ['title' => 'Adesivo', 'description' => null, 'cost' => 30, 'stock' => 2]);
        $rewards->redeem($student, $classroom, DB::table('classroom_rewards')->sole()->id, (string) Str::uuid());
        $rewards->award($otherClassroom->teacher, $otherClassroom, $student->id, 7, 'Ponto de outra turma', (string) Str::uuid());

        $page = Livewire::actingAs($teacher)->test(StudentActivity::class, ['classroom' => $classroom, 'studentId' => $student->id]);

        $page->assertViewHas('points', ['activities' => 10, 'teacher' => 40, 'shop' => -30, 'earned' => 50, 'balance' => 20])
            ->assertSeeInOrder(['De onde vieram os SenaCoins', 'Atividades e jogos', '+10', 'Dados pelo professor', '+40', 'Lojinha', '-30'])
            ->assertSeeInOrder(['-30', 'Resgate de Adesivo', 'Resgate na lojinha', '+40', 'Ajudou a turma', 'Dado por '.$teacher->name, '+10', 'Quiz · Quiz de HTML · 2 de 3 acertos', 'Automático'])
            ->assertDontSee('Ponto de outra turma');
    }

    public function test_student_detail_does_not_exist_for_who_is_not_actively_enrolled(): void
    {
        $classroom = Classroom::factory()->create();
        $removed = Enrollment::factory()->for($classroom)->removed()->create()->user;
        $outsider = Enrollment::factory()->create()->user;

        Livewire::actingAs($classroom->teacher)->test(Progress::class, ['classroom' => $classroom])
            ->call('showStudent', $outsider->id)
            ->assertNotFound();

        Livewire::actingAs($classroom->teacher)->test(StudentActivity::class, ['classroom' => $classroom, 'studentId' => $removed->id])->assertNotFound();
        Livewire::actingAs($classroom->teacher)->test(StudentActivity::class, ['classroom' => $classroom, 'studentId' => $outsider->id])->assertNotFound();
    }

    public function test_student_timeline_never_shows_what_happened_in_other_classrooms(): void
    {
        $classroom = Classroom::factory()->create();
        $student = $this->enroll($classroom, 'Ana Lima');
        $otherClassroom = Enrollment::factory()->for($student)->create()->classroom;

        AuditLog::create(['actor_id' => $student->id, 'classroom_id' => $classroom->id, 'action' => 'quiz.answered', 'metadata' => ['title' => 'Quiz desta turma', 'score' => 2, 'total' => 5]]);
        AuditLog::create(['actor_id' => $student->id, 'classroom_id' => $otherClassroom->id, 'action' => 'quiz.answered', 'metadata' => ['title' => 'Quiz de outra turma']]);
        AuditLog::create(['actor_id' => $student->id, 'action' => 'auth.login']);
        AuditLog::create(['actor_id' => $student->id, 'action' => 'auth.failed']);

        Livewire::actingAs($classroom->teacher)->test(StudentActivity::class, ['classroom' => $classroom, 'studentId' => $student->id])
            ->assertSee(['Quiz desta turma', '2 de 5 acertos', 'Entrou no sistema'])
            ->assertDontSee(['Quiz de outra turma', 'Errou a senha']);
    }

    public function test_progress_counts_cover_quizzes_reflections_and_polls(): void
    {
        $classroom = Classroom::factory()->create();
        $student = $this->enroll($classroom, 'Ana Lima');
        $classmate = $this->enroll($classroom, 'Bia Souza');
        $quiz = Quiz::factory()->for($classroom)->published()->create();
        Quiz::factory()->for($classroom)->create();
        Post::factory()->for($classroom)->create(['type' => PostType::Reflection]);
        $poll = $this->poll($classroom, 'Votação do tema');
        $elsewhere = Quiz::factory()->published()->create();

        QuizAttempt::create(['user_id' => $student->id, 'quiz_id' => $quiz->id, 'score' => 1, 'total' => 1, 'answers' => []]);
        QuizAttempt::create(['user_id' => $student->id, 'quiz_id' => $elsewhere->id, 'score' => 1, 'total' => 1, 'answers' => []]);
        $this->respond($poll, $student);

        $counted = ClassroomProgress::students($classroom);
        ClassroomProgress::addCounts($counted, $classroom);
        $learner = $counted->findOrFail($student->id);

        $this->assertSame(['quiz' => 1, 'form' => 0, 'mural' => 0, 'reflection' => 1, 'poll' => 1, 'word_cloud' => 0, 'review_cards' => 0], ClassroomProgress::totals($classroom));
        $this->assertSame(['completed' => 2, 'total' => 3], ClassroomProgress::forStudent($student));
        $this->assertSame([1, 0, 1], [(int) $learner->quiz_count, (int) $learner->reflection_count, (int) $learner->poll_count]);
        $completedKeys = ClassroomProgress::completedKeys($classroom, [$student->id, $classmate->id]);
        $this->assertSame([$student->id], array_keys($completedKeys));
        $this->assertEqualsCanonicalizing(["quiz:{$quiz->id}", "poll:{$poll->id}"], $completedKeys[$student->id]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function enroll(Classroom $classroom, string $name, array $attributes = []): User
    {
        return Enrollment::factory()->for($classroom)->for(User::factory()->state(['name' => $name, ...$attributes]))->create()->user;
    }

    private function poll(Classroom $classroom, string $title): Post
    {
        return Post::factory()->for($classroom)->create(['type' => PostType::Poll, 'title' => $title, 'poll_options' => ['Sim', 'Não']]);
    }

    private function respond(Post $post, User $student): void
    {
        DB::table('post_responses')->insert(['post_id' => $post->id, 'user_id' => $student->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    /**
     * A classroom with a quiz and a poll: Ana did both, Bia only the quiz, Caio only opened the classroom and Davi never came.
     */
    private function classroomWithFourStudents(): Classroom
    {
        $classroom = Classroom::factory()->create();
        $quiz = Quiz::factory()->for($classroom)->published()->create();
        $poll = $this->poll($classroom, 'Votação do tema');
        $ana = $this->enroll($classroom, 'Ana Lima', ['last_seen_at' => now()]);
        $bia = $this->enroll($classroom, 'Bia Souza', ['last_seen_at' => now()]);
        $caio = $this->enroll($classroom, 'Caio Reis', ['last_seen_at' => now()]);
        $this->enroll($classroom, 'Davi Nunes');

        QuizAttempt::create(['user_id' => $ana->id, 'quiz_id' => $quiz->id, 'score' => 1, 'total' => 1, 'answers' => []]);
        QuizAttempt::create(['user_id' => $bia->id, 'quiz_id' => $quiz->id, 'score' => 0, 'total' => 1, 'answers' => []]);
        $this->respond($poll, $ana);
        AuditLog::create(['actor_id' => $caio->id, 'classroom_id' => $classroom->id, 'action' => 'classroom.viewed']);

        return $classroom;
    }
}
