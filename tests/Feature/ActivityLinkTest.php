<?php

namespace Tests\Feature;

use App\Actions\Settings\SetEmailConfirmation;
use App\Enums\EnrollmentStatus;
use App\Enums\PostType;
use App\Livewire\Account\ChangePassword;
use App\Livewire\Classrooms\Feed;
use App\Livewire\Classrooms\ReviewCardsEditor;
use App\Livewire\Classrooms\Tools;
use App\Livewire\Forms\Editor as FormEditor;
use App\Livewire\Forms\Index as Forms;
use App\Livewire\QuestionGames\Library;
use App\Livewire\Quizzes\Editor as QuizEditor;
use App\Livewire\Quizzes\Index as Quizzes;
use App\Livewire\Quizzes\LiveRoom;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Form;
use App\Models\LiveQuiz;
use App\Models\Post;
use App\Models\Quiz;
use App\Models\User;
use App\Support\ClassroomTheme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Js;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * The address the teacher copies as soon as an activity is published and pastes in Teams. Whoever opens it logs in
 * and, being in the class, lands on the activity.
 */
class ActivityLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_gets_the_link_of_a_post_on_publishing_it_and_later_in_its_menu(): void
    {
        $classroom = Classroom::factory()->create();

        $mural = Livewire::actingAs($classroom->teacher)->test(Feed::class, ['classroom' => $classroom])
            ->set('type', PostType::Activity->value)->set('title', 'Ler o capítulo 3')
            ->call('publish')->assertHasNoErrors();

        $link = url('/publicacoes/'.Post::sole()->id);
        $mural->assertDispatched('toast', message: 'Publicado no mural.', link: $link)
            ->assertSeeHtml("\$copyLink('{$link}')");

        Livewire::actingAs($this->student($classroom))->test(Feed::class, ['classroom' => $classroom])
            ->assertSee('Ler o capítulo 3')->assertDontSeeHtml('$copyLink(');
    }

    public function test_teacher_gets_the_link_of_a_quiz_and_of_a_form_on_publishing_them(): void
    {
        $classroom = Classroom::factory()->create();
        $quiz = Quiz::factory()->for($classroom)->hasQuestions(1)->create();
        $form = Form::factory()->for($classroom)->create();

        Livewire::actingAs($classroom->teacher)->test(Quizzes::class, ['classroom' => $classroom])
            ->assertDontSeeHtml('$copyLink(')
            ->call('publish', $quiz->id)->assertHasNoErrors()
            ->assertDispatched('toast', link: url("/quizzes/{$quiz->id}"))
            ->assertSeeHtml("\$copyLink('".url("/quizzes/{$quiz->id}")."')");
        Livewire::actingAs($classroom->teacher)->test(Forms::class, ['classroom' => $classroom])
            ->assertDontSeeHtml('$copyLink(')
            ->call('publish', $form->id)->assertHasNoErrors()
            ->assertDispatched('toast', link: route('forms.show', $form))
            ->assertSeeHtml("\$copyLink('".route('forms.show', $form)."')");

        $this->assertSame(
            [route('quizzes.show', $quiz), route('forms.show', $form)],
            $classroom->posts()->orderBy('id')->get()->map->shareUrl()->all(),
        );
    }

    public function test_link_follows_the_teacher_from_the_editors_to_the_next_page(): void
    {
        $classroom = Classroom::factory()->create();

        Livewire::actingAs($classroom->teacher)->test(QuizEditor::class, ['classroom' => $classroom])
            ->set('title', 'Quiz de HTML')->set('questions.0.prompt', 'Qual tag cria um link?')
            ->set('questions.0.options.0', 'a')->set('questions.0.options.1', 'p')->set('questions.0.correct', 0)
            ->call('saveAndPublish')->assertHasNoErrors()->assertRedirect();
        $this->assertSame(route('quizzes.show', Quiz::sole()), session('toast-link'));

        Livewire::actingAs($classroom->teacher)->test(FormEditor::class, ['classroom' => $classroom])
            ->set('title', 'Revisão de HTML')
            ->set('questions', [['type' => 'essay', 'prompt' => 'O que você aprendeu?', 'required' => true, 'options' => []]])
            ->call('saveAndPublish')->assertHasNoErrors()->assertRedirect();
        $this->assertSame(route('forms.show', Form::sole()), session('toast-link'));

        // The bell asks for news before the next page opens, and a message that lasts one request would be gone.
        session()->ageFlashData();
        session()->ageFlashData();

        $this->actingAs($classroom->teacher)->get(route('classrooms.show', $classroom))
            ->assertOk()->assertSeeHtml('toasts('.Js::from(['message' => 'Formulário publicado no mural.', 'link' => route('forms.show', Form::sole())])->toHtml().')');
        $this->get(route('classrooms.show', $classroom))->assertOk()->assertSeeHtml('toasts(null)');
    }

    /**
     * @param  array<string, string>  $fields
     */
    #[TestWith(['publishReflection', ['reflectionTitle' => 'O que ficou da aula?']], 'reflexão')]
    #[TestWith(['publishPoll', ['pollQuestion' => 'Entenderam?', 'pollOptions' => "Sim\nNão"]], 'votação')]
    #[TestWith(['publishWordCloud', ['cloudQuestion' => 'O que é um link?']], 'nuvem de palavras')]
    #[TestWith(['publishQuestionBox', ['boxTitle' => 'Dúvidas da aula']], 'caixa de dúvidas')]
    public function test_lesson_tool_takes_the_teacher_to_the_mural_with_the_link(string $action, array $fields): void
    {
        $classroom = Classroom::factory()->create();

        Livewire::actingAs($classroom->teacher)->test(Tools::class, ['classroom' => $classroom])
            ->set($fields)->call($action)->assertHasNoErrors()
            ->assertRedirect(route('classrooms.show', $classroom));

        $this->assertSame(route('posts.show', Post::sole()), session('toast-link'));
        $this->assertNotEmpty(session('toast'));
    }

    public function test_review_cards_draws_groups_and_matches_come_with_the_link_too(): void
    {
        $classroom = Classroom::factory()->create();
        $this->student($classroom);
        $this->student($classroom);

        Livewire::actingAs($classroom->teacher)->test(ReviewCardsEditor::class, ['classroom' => $classroom])
            ->set('deckTitle', 'Revisão de HTML')
            ->set('cards', [['front' => 'O que faz a tag a?', 'back' => 'Cria um link.'], ['front' => 'E a img?', 'back' => 'Mostra uma imagem.']])
            ->call('publish')->assertHasNoErrors();
        $this->assertSame(route('posts.show', Post::sole()), session('toast-link'));

        Livewire::actingAs($classroom->teacher)->test(Tools::class, ['classroom' => $classroom])
            ->call('drawStudent')->call('publishDraw')
            ->assertDispatched('toast', link: route('posts.show', Post::query()->firstWhere('type', PostType::Draw)))
            ->call('drawGroups')->call('publishGroups')
            ->assertDispatched('toast', link: route('posts.show', Post::query()->firstWhere('type', PostType::Groups)));

        $room = LiveQuiz::factory()->for($classroom)->create();
        Livewire::actingAs($classroom->teacher)->test(LiveRoom::class, ['liveQuiz' => $room])
            ->assertSeeHtml("\$copyLink('".route('quizzes.live', $room)."')")
            ->call('publishToMural')->assertDispatched('toast', link: route('quizzes.live', $room));
    }

    public function test_open_match_has_its_link_in_the_game_library(): void
    {
        $room = LiveQuiz::factory()->create(['game_settings' => ['theme' => ClassroomTheme::resolve('orbit'), 'topic' => null, 'intro' => null]]);

        Livewire::actingAs($room->classroom->teacher)->test(Library::class, ['classroom' => $room->classroom])
            ->assertSeeHtml("\$copyLink('".route('quizzes.live', $room)."')");
        Livewire::actingAs($this->student($room->classroom))->test(Library::class, ['classroom' => $room->classroom])
            ->assertDontSeeHtml('$copyLink(');
    }

    #[TestWith(['mural'])]
    #[TestWith(['quiz'])]
    #[TestWith(['form'])]
    #[TestWith(['match'])]
    public function test_student_logs_in_and_lands_on_the_activity(string $kind): void
    {
        $classroom = Classroom::factory()->create(['name' => 'Programação Web T1']);
        $student = $this->student($classroom);
        $link = $this->link($classroom, $kind, 'Revisão de links');

        $this->get($link)->assertRedirect(route('login'));
        $this->get(route('login'))->assertOk()->assertSee('Entre na sua conta para abrir a atividade.')
            ->assertDontSee(['Revisão de links', 'Programação Web T1']);
        $this->post(route('login.store'), ['email' => $student->email, 'password' => 'password'])->assertRedirect($link);

        $this->followingRedirects()->get($link)->assertOk()->assertSee('Revisão de links');
    }

    public function test_link_of_a_post_points_to_its_place_on_the_mural_and_keeps_the_entrance_curtain(): void
    {
        $post = Post::factory()->create();
        $student = $this->student($post->classroom);

        $this->get(route('posts.show', $post));
        $this->post(route('login.store'), ['email' => $student->email, 'password' => 'password']);

        $this->get(route('posts.show', $post))->assertRedirect(url("/turmas/{$post->classroom_id}#post-{$post->id}"));
        $this->get(route('classrooms.show', $post->classroom))->assertOk()->assertSee('Fase iniciada!');
    }

    public function test_plain_login_says_nothing_about_an_activity(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));

        $this->get(route('login'))->assertOk()->assertDontSee('para abrir a atividade');
        $this->get(route('home'))->assertOk()->assertDontSee('para abrir a atividade');
    }

    public function test_link_opens_for_the_people_of_the_class_even_after_it_closes(): void
    {
        $post = Post::factory()->for(Classroom::factory()->archived())->create();

        foreach ([$this->student($post->classroom), $post->classroom->teacher, User::factory()->admin()->create()] as $person) {
            $this->actingAs($person)->get(route('posts.show', $post))->assertRedirect();
        }
    }

    #[TestWith(['mural'])]
    #[TestWith(['quiz'])]
    #[TestWith(['form'])]
    #[TestWith(['match'])]
    public function test_student_outside_the_class_gets_the_same_404_for_a_real_and_for_an_invented_activity(string $kind): void
    {
        $classroom = Classroom::factory()->create(['name' => 'Programação Web T1']);
        $link = $this->link($classroom, $kind, 'Revisão de links');
        foreach ([
            User::factory()->create(),
            Enrollment::factory()->for($classroom)->pending()->create()->user,
            Enrollment::factory()->for($classroom)->removed()->create()->user,
        ] as $student) {
            foreach ([$link, $this->invented($link)] as $address) {
                $this->actingAs($student)->get($address)->assertNotFound()
                    ->assertSee('Esta atividade não abriu')
                    ->assertSeeHtml('href="'.route('classrooms.browse').'"')
                    ->assertDontSee(['Revisão de links', 'Programação Web T1']);
            }
        }

        $this->actingAs(User::factory()->teacher()->create())->get($link)->assertNotFound()
            ->assertSee('Página não encontrada')->assertDontSee('Esta atividade não abriu');
    }

    public function test_new_student_comes_back_to_the_link_through_the_email_confirmation_and_the_approval(): void
    {
        $post = Post::factory()->create();
        $link = route('posts.show', $post);

        $this->get($link)->assertRedirect(route('login'));
        $this->get(route('home'))->assertOk()->assertSee('Crie a sua conta e entre na turma para abrir a atividade.');
        $this->signUp()->assertRedirect($link);
        $this->get($link)->assertRedirect(route('verification.notice'));

        $student = User::query()->firstWhere('email', 'ana@example.test');
        $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $student->id, 'hash' => sha1($student->email)]))
            ->assertRedirect($link);
        $this->get($link)->assertNotFound()->assertSeeInOrder(['E-mail confirmado. Boas-vindas ao ZeraFase!', 'Esta atividade não abriu']);

        $enrollment = Enrollment::factory()->for($post->classroom)->for($student)->pending()->create();
        $this->get($link)->assertNotFound()->assertDontSee('E-mail confirmado');

        $enrollment->update(['status' => EnrollmentStatus::Active]);
        $this->get($link)->assertRedirect(url("/turmas/{$post->classroom_id}#post-{$post->id}"));
    }

    public function test_new_account_goes_straight_to_the_link_while_the_email_confirmation_is_off(): void
    {
        app(SetEmailConfirmation::class)->handle(User::factory()->admin()->create(), false);
        $link = route('posts.show', Post::factory()->create());

        $this->get($link)->assertRedirect(route('login'));
        $this->signUp()->assertRedirect($link);
        $this->get($link)->assertNotFound()->assertSee('Esta atividade não abriu');
    }

    public function test_student_with_a_temporary_password_reaches_the_activity_after_choosing_a_new_one(): void
    {
        $post = Post::factory()->create();
        $student = User::factory()->create(['must_change_password' => true]);
        Enrollment::factory()->for($post->classroom)->for($student)->create();
        $link = route('posts.show', $post);

        $this->get($link)->assertRedirect(route('login'));
        $this->post(route('login.store'), ['email' => $student->email, 'password' => 'password'])->assertRedirect($link);
        $this->get($link)->assertRedirect(route('password.change'));

        Livewire::test(ChangePassword::class)
            ->set('password', 'minha-senha-nova-123')->set('password_confirmation', 'minha-senha-nova-123')
            ->call('save')->assertHasNoErrors()->assertRedirect($link);
    }

    public function test_link_of_a_file_is_not_a_page_to_come_back_to_after_the_new_password(): void
    {
        $post = Post::factory()->create(['file_path' => 'posts/apostila.pdf', 'file_name' => 'apostila.pdf']);
        $student = User::factory()->create(['must_change_password' => true]);
        Enrollment::factory()->for($post->classroom)->for($student)->create();

        $this->actingAs($student)->get(route('posts.attachment', $post))->assertRedirect(route('password.change'));

        Livewire::test(ChangePassword::class)
            ->set('password', 'minha-senha-nova-123')->set('password_confirmation', 'minha-senha-nova-123')
            ->call('save')->assertHasNoErrors()->assertRedirect(route('dashboard'));
    }

    /**
     * @param  array<string, mixed>  $account
     */
    #[TestWith([['email_verified_at' => null], 'verification.notice'], 'e-mail por confirmar')]
    #[TestWith([['must_change_password' => true], 'password.change'], 'senha provisória')]
    public function test_account_that_cannot_enter_yet_never_finds_out_which_activities_exist(array $account, string $page): void
    {
        $classroom = Classroom::factory()->create();

        foreach (['mural', 'quiz', 'form', 'match'] as $kind) {
            $link = $this->link($classroom, $kind, 'Revisão de links');

            foreach ([$link, $this->invented($link)] as $address) {
                $this->actingAs(User::factory()->create($account))->get($address)->assertRedirect(route($page));
            }
        }
    }

    private function student(Classroom $classroom): User
    {
        return Enrollment::factory()->for($classroom)->create()->user;
    }

    /**
     * The link of a published activity of each kind that has a page of its own, or of a post on the mural.
     */
    private function link(Classroom $classroom, string $kind, string $title): string
    {
        return match ($kind) {
            'mural' => route('posts.show', Post::factory()->for($classroom)->create(['title' => $title])),
            'quiz' => route('quizzes.show', Quiz::factory()->for($classroom)->published()->hasQuestions(1)->create(['title' => $title])),
            'form' => route('forms.show', Form::factory()->for($classroom)->published()->create(['title' => $title])),
            'match' => route('quizzes.live', LiveQuiz::factory()->for($classroom)->create(['title' => $title])),
        };
    }

    /**
     * The same address for an activity that does not exist.
     */
    private function invented(string $link): string
    {
        return preg_replace('/\d+(?=\D*$)/', '99999', $link);
    }

    private function signUp(): TestResponse
    {
        return $this->post(route('register.store'), [
            'name' => 'Ana Souza',
            'email' => 'ana@example.test',
            'password' => 'senha-de-teste-123',
            'password_confirmation' => 'senha-de-teste-123',
        ]);
    }
}
