<?php

namespace Tests\Feature;

use App\Enums\ClassroomStatus;
use App\Enums\PointTiming;
use App\Enums\PostType;
use App\Enums\QuizStatus;
use App\Livewire\Quizzes\Editor;
use App\Livewire\Quizzes\Index;
use App\Livewire\Quizzes\Play;
use App\Livewire\Quizzes\Results;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Post;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Models\User;
use App\Notifications\ClassroomNotice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class QuizTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_creates_and_publishes_a_quiz_on_the_feed(): void
    {
        $classroom = Classroom::factory()->create();

        $this->fillEditor($classroom)->call('saveAndPublish')->assertHasNoErrors();

        $quiz = Quiz::sole();

        $this->assertSame(QuizStatus::Published, $quiz->status);
        $this->assertSame(1, $quiz->questions()->count());
        $this->assertSame(PostType::Quiz, Post::sole()->type);
        $this->assertSame($quiz->id, Post::sole()->quiz_id);
    }

    public function test_draft_stays_out_of_the_feed_and_hidden_from_students(): void
    {
        $classroom = Classroom::factory()->create();
        $student = Enrollment::factory()->for($classroom)->create()->user;

        $this->fillEditor($classroom)->call('saveDraft')->assertHasNoErrors();

        $quiz = Quiz::sole();

        $this->assertDatabaseCount('posts', 0);
        $this->actingAs($student)->get(route('quizzes.show', $quiz))->assertNotFound();

        Livewire::actingAs($student)->test(Index::class, ['classroom' => $classroom])
            ->assertDontSee($quiz->title);
    }

    public function test_question_needs_a_prompt_and_filled_options(): void
    {
        $classroom = Classroom::factory()->create();

        Livewire::actingAs($classroom->teacher)->test(Editor::class, ['classroom' => $classroom])
            ->set('title', 'Quiz')
            ->call('saveDraft')
            ->assertHasErrors(['questions.0.prompt', 'questions.0.options.0'])
            ->assertSee('Preencha o campo pergunta.');

        $this->assertDatabaseCount('quizzes', 0);
    }

    public function test_correct_option_must_exist(): void
    {
        $classroom = Classroom::factory()->create();

        $this->fillEditor($classroom)
            ->set('questions.0.correct', 4)
            ->call('saveDraft')
            ->assertHasErrors(['questions.0.correct']);
    }

    public function test_removing_an_option_keeps_the_answer_key_on_the_same_option(): void
    {
        $classroom = Classroom::factory()->create();

        $this->fillEditor($classroom)
            ->call('addOption', 0)
            ->call('addOption', 0)
            ->call('addOption', 0)
            ->set('questions.0.options.2', '<div>')
            ->set('questions.0.options.3', '<span>')
            ->set('questions.0.options.4', '<img>')
            ->set('questions.0.correct', 2)
            ->call('removeOption', 0, 0)
            ->assertSet('questions.0.options.1', '<div>')
            ->assertSet('questions.0.correct', 1)
            ->call('removeOption', 0, 3)
            ->assertSet('questions.0.correct', 1)
            ->call('removeOption', 0, 1)
            ->assertSet('questions.0.correct', null)
            ->call('saveDraft')
            ->assertHasErrors(['questions.0.correct'])
            ->assertSee('Marque a alternativa correta.');

        $this->assertDatabaseCount('quizzes', 0);
    }

    public function test_options_must_be_a_sequential_list(): void
    {
        $classroom = Classroom::factory()->create();

        $this->fillEditor($classroom)
            ->set('questions.0.options', [5 => '<a>', 9 => '<p>'])
            ->set('questions.0.correct', 5)
            ->call('saveDraft')
            ->assertHasErrors(['questions.0.options']);

        $this->assertDatabaseCount('quizzes', 0);
    }

    public function test_archived_classroom_takes_no_answers_and_no_quiz_changes(): void
    {
        [$quiz, $student] = $this->publishedQuiz();
        $classroom = $quiz->classroom;
        $questions = $quiz->questions()->get();
        $draft = Quiz::factory()->for($classroom)->create(['title' => 'Rascunho antigo']);
        QuizQuestion::factory()->for($draft)->create();
        $classroom->forceFill(['status' => ClassroomStatus::Archived])->save();

        Livewire::actingAs($student)->test(Play::class, ['quiz' => $quiz])
            ->assertDontSee('Enviar respostas')
            ->set("answers.{$questions[0]->id}", 0)
            ->set("answers.{$questions[1]->id}", 1)
            ->call('submit')
            ->assertHasErrors(['answers']);

        $this->assertDatabaseCount('quiz_attempts', 0);

        Livewire::actingAs($classroom->teacher)->test(Index::class, ['classroom' => $classroom])
            ->assertDontSee('Publicar')
            ->call('publish', $draft->id)
            ->assertHasErrors(['title']);

        Livewire::actingAs($classroom->teacher)->test(Editor::class, ['quiz' => $draft])
            ->set('title', 'Título novo')
            ->call('saveDraft')
            ->assertHasErrors(['title']);

        $this->assertSame(QuizStatus::Draft, $draft->refresh()->status);
        $this->assertSame('Rascunho antigo', $draft->title);
    }

    public function test_student_cannot_open_the_editor(): void
    {
        $enrollment = Enrollment::factory()->create();

        $this->actingAs($enrollment->user)
            ->get(route('quizzes.create', $enrollment->classroom))
            ->assertForbidden();
    }

    public function test_student_answers_and_gets_the_score(): void
    {
        [$quiz, $student] = $this->publishedQuiz();
        $questions = $quiz->questions()->get();

        Livewire::actingAs($student)->test(Play::class, ['quiz' => $quiz])
            ->assertDontSee('Explicação secreta')
            ->assertDontSee('Correta')
            ->set("answers.{$questions[0]->id}", 0)
            ->set("answers.{$questions[1]->id}", 0)
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSee('1 de 2')
            ->assertSee('Explicação secreta');

        $this->assertDatabaseHas('quiz_attempts', ['quiz_id' => $quiz->id, 'user_id' => $student->id, 'score' => 1, 'total' => 2]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'quiz.answered']);
    }

    public function test_answering_pays_once_the_share_of_the_quiz_value_that_was_right(): void
    {
        [$quiz, $student] = $this->publishedQuiz();
        $classmate = Enrollment::factory()->for($quiz->classroom)->create()->user;
        $questions = $quiz->questions()->get();

        foreach ([[$student, 1], [$student, 0], [$classmate, 0]] as [$user, $secondAnswer]) {
            Livewire::actingAs($user)->test(Play::class, ['quiz' => $quiz])
                ->set("answers.{$questions[0]->id}", 0)
                ->set("answers.{$questions[1]->id}", $secondAnswer)
                ->call('submit');
        }

        // The classroom default makes the quiz worth 10: 2 of 2 right pays 10 and 1 of 2 pays 5.
        $this->assertSame(10, $this->shopPoints($student));
        $this->assertSame(5, $this->shopPoints($classmate));
        $this->assertDatabaseCount('classroom_point_entries', 2);
    }

    public function test_teacher_sets_how_much_the_quiz_is_worth_and_when_it_pays(): void
    {
        $classroom = Classroom::factory()->create();

        $this->fillEditor($classroom)->assertSet('points', '10')
            ->set('points', '1001')->call('saveAndPublish')->assertHasErrors(['points' => 'between'])
            ->set('points', '30')->set('pointsTiming', 'later')->call('saveAndPublish')->assertHasNoErrors();

        $quiz = Quiz::sole();
        $this->assertSame(30, $quiz->points);
        $this->assertSame(PointTiming::Later, $quiz->points_timing);
    }

    public function test_quiz_that_pays_later_credits_who_answered_only_when_the_teacher_releases(): void
    {
        Notification::fake();
        [$quiz, $student] = $this->publishedQuiz();
        $quiz->update(['points' => 20, 'points_timing' => PointTiming::Later]);
        $questions = $quiz->questions()->get();

        Livewire::actingAs($student)->test(Play::class, ['quiz' => $quiz])
            ->set("answers.{$questions[0]->id}", 0)->set("answers.{$questions[1]->id}", 0)->call('submit')
            ->assertSee('+10 SenaCoins quando o professor liberar');
        $this->assertDatabaseCount('classroom_point_entries', 0);

        Livewire::actingAs($quiz->classroom->teacher)->test(Results::class, ['quiz' => $quiz])
            ->assertSee('1 aluno esperando os SenaCoins')
            ->call('releasePoints')->call('releasePoints')
            ->assertSee('+10 SenaCoins');

        $this->assertSame(10, $this->shopPoints($student));
        $this->assertDatabaseCount('classroom_point_entries', 1);
        Notification::assertSentToTimes($student, ClassroomNotice::class, 1);
        Livewire::actingAs($student)->test(Play::class, ['quiz' => $quiz])->assertSee('+10 SenaCoins na lojinha');
    }

    public function test_teacher_changes_the_value_of_a_quiz_that_already_has_answers(): void
    {
        [$quiz, $student] = $this->publishedQuiz();
        QuizAttempt::create(['quiz_id' => $quiz->id, 'user_id' => $student->id, 'score' => 1, 'total' => 2, 'answers' => []]);

        Livewire::actingAs($quiz->classroom->teacher)->test(Results::class, ['quiz' => $quiz])
            ->set('points', '40')->set('pointsTiming', 'later')->call('savePoints')->assertHasNoErrors();

        $quiz->refresh();
        $this->assertSame(40, $quiz->points);
        $this->assertSame(PointTiming::Later, $quiz->points_timing);
        $this->assertDatabaseHas('audit_logs', ['action' => 'points.configured', 'classroom_id' => $quiz->classroom_id]);
    }

    public function test_closed_classroom_keeps_the_quiz_points_locked(): void
    {
        [$quiz, $student] = $this->publishedQuiz();
        $quiz->update(['points_timing' => PointTiming::Later]);
        QuizAttempt::create(['quiz_id' => $quiz->id, 'user_id' => $student->id, 'score' => 2, 'total' => 2, 'answers' => []]);
        $quiz->classroom->forceFill(['status' => ClassroomStatus::Archived])->save();

        Livewire::actingAs($quiz->classroom->teacher)->test(Results::class, ['quiz' => $quiz])
            ->assertSee('Reabra a turma para dar os SenaCoins.')->assertDontSeeHtml('wire:click="releasePoints"')
            ->call('releasePoints')->assertHasErrors(['points']);

        $this->assertDatabaseCount('classroom_point_entries', 0);
    }

    public function test_second_attempt_does_not_change_the_score(): void
    {
        [$quiz, $student] = $this->publishedQuiz();
        $questions = $quiz->questions()->get();

        QuizAttempt::create([
            'quiz_id' => $quiz->id,
            'user_id' => $student->id,
            'score' => 0,
            'total' => 2,
            'answers' => [$questions[0]->id => 1, $questions[1]->id => 0],
        ]);

        Livewire::actingAs($student)->test(Play::class, ['quiz' => $quiz])
            ->set("answers.{$questions[0]->id}", 0)
            ->set("answers.{$questions[1]->id}", 1)
            ->call('submit');

        $this->assertSame(0, QuizAttempt::sole()->score);
    }

    public function test_every_question_needs_a_real_answer(): void
    {
        [$quiz, $student] = $this->publishedQuiz();
        $questions = $quiz->questions()->get();

        Livewire::actingAs($student)->test(Play::class, ['quiz' => $quiz])
            ->set("answers.{$questions[0]->id}", 0)
            ->set("answers.{$questions[1]->id}", 99)
            ->call('submit')
            ->assertHasErrors(['answers'])
            ->assertSee('Responda todas as perguntas antes de enviar.');

        $this->assertDatabaseCount('quiz_attempts', 0);
    }

    public function test_teacher_cannot_submit_answers(): void
    {
        [$quiz] = $this->publishedQuiz();

        Livewire::actingAs($quiz->classroom->teacher)->test(Play::class, ['quiz' => $quiz])
            ->call('submit')
            ->assertForbidden();
    }

    public function test_outsider_gets_not_found(): void
    {
        [$quiz] = $this->publishedQuiz();

        $this->actingAs(User::factory()->create())->get(route('quizzes.show', $quiz))->assertNotFound();
        $this->actingAs(User::factory()->teacher()->create())->get(route('quizzes.results', $quiz))->assertNotFound();
    }

    public function test_quiz_with_answers_cannot_be_edited(): void
    {
        [$quiz, $student] = $this->publishedQuiz();

        QuizAttempt::create(['quiz_id' => $quiz->id, 'user_id' => $student->id, 'score' => 1, 'total' => 2, 'answers' => []]);

        Livewire::actingAs($quiz->classroom->teacher)->test(Editor::class, ['quiz' => $quiz])
            ->call('saveDraft')
            ->assertSee('Este quiz já tem respostas e não pode mais ser alterado.');
    }

    public function test_results_show_who_did_not_answer(): void
    {
        [$quiz, $student] = $this->publishedQuiz();
        Enrollment::factory()->for($quiz->classroom)->for(User::factory()->state(['name' => 'Quem Faltou']))->create();

        QuizAttempt::create(['quiz_id' => $quiz->id, 'user_id' => $student->id, 'score' => 2, 'total' => 2, 'answers' => []]);

        $this->actingAs($quiz->classroom->teacher)
            ->get(route('quizzes.results', $quiz))
            ->assertOk()
            ->assertSee('1 de 2')
            ->assertSeeInOrder(['Quem Faltou', 'Não respondeu']);
    }

    private function fillEditor(Classroom $classroom): Testable
    {
        return Livewire::actingAs($classroom->teacher)->test(Editor::class, ['classroom' => $classroom])
            ->set('title', 'Quiz de HTML')
            ->set('questions.0.prompt', 'Qual tag cria um link?')
            ->set('questions.0.options.0', '<a>')
            ->set('questions.0.options.1', '<p>')
            ->set('questions.0.correct', 0);
    }

    private function shopPoints(User $student): int
    {
        return (int) DB::table('classroom_point_entries')->where('user_id', $student->id)->sum('amount');
    }

    /**
     * @return array{Quiz, User}
     */
    private function publishedQuiz(): array
    {
        $quiz = Quiz::factory()->published()->create();
        QuizQuestion::factory()->for($quiz)->create(['position' => 1, 'correct_option' => 0, 'explanation' => 'Explicação secreta']);
        QuizQuestion::factory()->for($quiz)->create(['position' => 2, 'correct_option' => 1]);

        return [$quiz, Enrollment::factory()->for($quiz->classroom)->create()->user];
    }
}
