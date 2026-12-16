<?php

namespace Tests\Feature;

use App\Actions\Settings\SetLessonAssistant;
use App\Actions\Users\SetAssistantPreference;
use App\Livewire\Account\AssistantSwitch;
use App\Livewire\Admin\Users;
use App\Livewire\Classrooms\Feed;
use App\Livewire\Classrooms\ReviewCardsEditor;
use App\Livewire\QuestionGames\Editor as GameEditor;
use App\Livewire\Quizzes\Editor as QuizEditor;
use App\Models\AuditLog;
use App\Models\Classroom;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AssistantSettingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config(['services.openai.key' => 'chave-de-teste']);
    }

    public function test_teacher_turns_the_ai_off_and_on_again_from_the_account_menu(): void
    {
        $teacher = User::factory()->teacher()->create();

        $this->actingAs($teacher)->get(route('dashboard'))->assertOk()->assertSeeLivewire(AssistantSwitch::class);

        $switch = Livewire::actingAs($teacher)->test(AssistantSwitch::class)
            ->assertSeeHtml('aria-checked="true"')
            ->call('setEnabled', false)
            ->call('setEnabled', false)
            ->assertDispatched('assistant-changed')
            ->assertSeeHtml('aria-checked="false"')
            ->assertSee('Desligada só para você.');

        $this->assertFalse($teacher->refresh()->ai_enabled);

        $switch->call('setEnabled', true)->assertSeeHtml('aria-checked="true"');

        $this->assertTrue($teacher->refresh()->ai_enabled);
        $this->assertSame(
            ['user.assistant_off', 'user.assistant_on'],
            AuditLog::query()->where('actor_id', $teacher->id)->whereLike('action', 'user.assistant%')->orderBy('id')->pluck('action')->all(),
        );
    }

    public function test_ai_disappears_and_is_refused_only_for_the_teacher_who_turned_it_off(): void
    {
        Http::fake();
        $classroom = Classroom::factory()->create();
        $other = Classroom::factory()->create();

        app(SetAssistantPreference::class)->handle($classroom->teacher, false);

        $this->assertAssistantIsOff($classroom);

        Livewire::actingAs($other->teacher)->test(QuizEditor::class, ['classroom' => $other])
            ->assertSee('Gerar perguntas com IA');
        Livewire::actingAs($other->teacher)->test(Feed::class, ['classroom' => $other])
            ->assertSee('Post com IA a partir de arquivo');

        Http::assertNothingSent();
    }

    public function test_mural_hides_the_ai_buttons_at_once_when_the_teacher_turns_it_off(): void
    {
        $classroom = Classroom::factory()->create();

        $feed = Livewire::actingAs($classroom->teacher)->test(Feed::class, ['classroom' => $classroom])
            ->assertSee('Post com IA a partir de arquivo');

        app(SetAssistantPreference::class)->handle($classroom->teacher, false);

        $feed->dispatch('assistant-changed')->assertDontSee('Post com IA a partir de arquivo');
    }

    public function test_admin_turns_the_ai_off_for_every_teacher_and_each_one_gets_their_choice_back(): void
    {
        Http::fake();
        $admin = User::factory()->admin()->create();
        $classroom = Classroom::factory()->create();

        $page = Livewire::actingAs($admin)->test(Users::class)
            ->assertSeeInOrder(['IA dos professores', 'Desligar a IA'])
            ->call('setAssistant', false)
            ->assertDispatched('toast', message: 'IA desligada para todos os professores.')
            ->assertSeeHtmlInOrder(['Desligada: os botões de IA somem para todos os professores.', 'Ligar a IA']);

        $this->assertAssistantIsOff($classroom);
        Livewire::actingAs($classroom->teacher)->test(AssistantSwitch::class)
            ->assertSee('A administração desligou a IA para todos os professores.')
            ->assertDontSeeHtml('role="switch"');

        Livewire::actingAs($admin);
        $page->call('setAssistant', true);

        Livewire::actingAs($classroom->teacher)->test(QuizEditor::class, ['classroom' => $classroom])
            ->assertSee('Gerar perguntas com IA');
        $this->assertSame(
            ['settings.assistant_off', 'settings.assistant_on'],
            AuditLog::query()->where('actor_id', $admin->id)->orderBy('id')->pluck('action')->all(),
        );
        Http::assertNothingSent();
    }

    public function test_admin_sees_that_the_ai_still_needs_a_key(): void
    {
        config(['services.openai.key' => null]);

        Livewire::actingAs(User::factory()->admin()->create())->test(Users::class)
            ->assertSee('Falta conectar a chave da OpenAI no servidor');
    }

    public function test_only_the_admin_changes_the_ai_of_the_site(): void
    {
        foreach ([User::factory()->teacher()->create(), User::factory()->create()] as $user) {
            try {
                app(SetLessonAssistant::class)->handle($user, false);
                $this->fail('Only the admin may change the AI of the site.');
            } catch (AuthorizationException) {
                // Refused, as expected.
            }
        }

        $this->assertDatabaseMissing('settings', ['key' => 'lesson_assistant']);
    }

    public function test_student_has_no_ai_to_turn_on_or_off(): void
    {
        $student = User::factory()->create();

        $this->actingAs($student)->get(route('dashboard'))->assertOk()->assertDontSeeLivewire(AssistantSwitch::class);

        $this->expectException(HttpException::class);
        app(SetAssistantPreference::class)->handle($student, false);
    }

    private function assertAssistantIsOff(Classroom $classroom): void
    {
        foreach ([QuizEditor::class, GameEditor::class] as $editor) {
            Livewire::actingAs($classroom->teacher)->test($editor, ['classroom' => $classroom])
                ->assertDontSee('Gerar perguntas com IA')
                ->set('aiPrompt', 'HTML')
                ->call('generateWithAi')
                ->assertNotFound();
        }

        Livewire::actingAs($classroom->teacher)->test(Feed::class, ['classroom' => $classroom])
            ->assertDontSee('Post com IA a partir de arquivo')
            ->call('compose', true)
            ->call('draftFromFile')
            ->assertNotFound();

        Livewire::actingAs($classroom->teacher)->test(ReviewCardsEditor::class, ['classroom' => $classroom])
            ->assertDontSee('Rascunho com IA')
            ->set('deckSubject', 'HTML')
            ->call('draftCards')
            ->assertNotFound();
    }
}
