<?php

namespace Tests\Feature;

use App\Livewire\Classrooms\Feed;
use App\Livewire\Quizzes\Editor;
use App\Livewire\Quizzes\Play;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Post;
use App\Models\Quiz;
use App\Models\QuizQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccessibilityTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('audiences')]
    public function test_every_audience_gets_the_accessibility_menu_and_vlibras(?string $role): void
    {
        $page = $role === null
            ? $this->get(route('home'))
            : $this->actingAs(User::factory()->create()->forceFill(['role' => $role]))->get(route('dashboard'));

        $page->assertOk()
            ->assertSeeHtml('<script src="https://vlibras.gov.br/app/vlibras-plugin.js" async></script>')
            ->assertSeeHtml('aria-controls="painel-acessibilidade"')
            ->assertSeeHtml('href="#conteudo"')
            ->assertSeeHtml('<main id="conteudo" tabindex="-1"')
            ->assertSeeInOrder(['Tamanho do texto', 'Alto contraste', 'Letra mais simples', 'Mais espaço no texto', 'Destacar links', 'Parar animações', 'Ouvir a página', 'Traduzir para Libras', 'Voltar ao padrão']);
    }

    /**
     * @return array<string, array{?string}>
     */
    public static function audiences(): array
    {
        return [
            'visitor' => [null],
            'student' => ['student'],
            'teacher' => ['teacher'],
            'administrator' => ['admin'],
        ];
    }

    public function test_error_page_keeps_the_accessibility_menu(): void
    {
        $this->get('/pagina-que-nao-existe')->assertNotFound()
            ->assertSeeHtml('aria-controls="painel-acessibilidade"')
            ->assertSeeHtml('vlibras-plugin.js');
    }

    public function test_student_can_listen_to_the_quiz_questions_and_to_the_mural(): void
    {
        $classroom = Classroom::factory()->create();
        $student = Enrollment::factory()->for($classroom)->create()->user;
        $post = Post::factory()->for($classroom)->create();
        $quiz = Quiz::factory()->for($classroom)->published()->create();
        $question = QuizQuestion::factory()->for($quiz)->create();

        Livewire::actingAs($student)->test(Play::class, ['quiz' => $quiz])
            ->assertSeeHtml("data-a11y-read=\"prompt-{$question->id} options-{$question->id} explanation-{$question->id}\"")
            ->assertSeeHtml("id=\"prompt-{$question->id}\"")
            ->assertSeeHtml("id=\"options-{$question->id}\"");

        Livewire::actingAs($student)->test(Feed::class, ['classroom' => $classroom])
            ->assertSeeHtml("data-a11y-read=\"post-titulo-{$post->id} post-texto-{$post->id} post-entrega-{$post->id}\"")
            ->assertSeeHtml("id=\"post-titulo-{$post->id}\"");
    }

    public function test_question_editor_ties_each_error_to_its_field(): void
    {
        $classroom = Classroom::factory()->create();

        Livewire::actingAs($classroom->teacher)->test(Editor::class, ['classroom' => $classroom])
            ->set('title', 'Quiz de HTML')
            ->call('saveDraft')
            ->assertHasErrors('questions.0.prompt')
            ->assertSeeHtml('aria-invalid="true" aria-describedby="prompt-0-erro"')
            ->assertSeeHtml('id="prompt-0-erro"');
    }
}
