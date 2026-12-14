<?php

namespace Tests\Feature;

use App\Livewire\QuestionGames\Editor as GameEditor;
use App\Livewire\Quizzes\Editor as QuizEditor;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Support\Ai\AssistantQuota;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

class LessonAssistantTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_ai_stays_off_until_a_key_is_configured(): void
    {
        Http::fake();
        $classroom = Classroom::factory()->create();

        Livewire::actingAs($classroom->teacher)->test(QuizEditor::class, ['classroom' => $classroom])
            ->assertSee('A IA ainda não foi conectada.')
            ->set('aiPrompt', 'HTML')
            ->call('generateWithAi')
            ->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_teacher_drafts_quiz_questions_from_a_prompt_and_nothing_is_saved(): void
    {
        $this->connectAssistant(['questions' => [
            $this->question('Qual tag cria um link?'),
            ['prompt' => 'Gabarito fora das alternativas', 'options' => ['A', 'B'], 'correct' => 7, 'explanation' => ''],
            ['prompt' => 'Alternativas repetidas', 'options' => ['Sim', 'sim'], 'correct' => 0, 'explanation' => ''],
            ['prompt' => '', 'options' => ['A', 'B'], 'correct' => 0, 'explanation' => ''],
        ]]);
        $classroom = Classroom::factory()->create();
        $student = Enrollment::factory()->for($classroom)->create()->user;

        Livewire::actingAs($classroom->teacher)->test(QuizEditor::class, ['classroom' => $classroom])
            ->set('aiPrompt', 'Links em HTML')
            ->set('aiCount', '3')
            ->call('generateWithAi')
            ->assertHasNoErrors()
            ->assertCount('questions', 1)
            ->assertSet('questions.0.prompt', 'Qual tag cria um link?')
            ->assertSet('questions.0.correct', 1)
            ->assertSet('aiPrompt', '');

        Http::assertSent(function (Request $request) use ($classroom, $student) {
            $body = json_encode($request->data(), JSON_UNESCAPED_UNICODE);

            return $request->url() === 'https://api.openai.com/v1/responses'
                && $request->hasHeader('Authorization', 'Bearer chave-de-teste')
                && $request['model'] === 'modelo-de-teste'
                && $request['store'] === false
                && $request['text']['format']['strict'] === true
                && str_contains($body, 'Links em HTML')
                && ! str_contains($body, $student->email)
                && ! str_contains($body, $student->name)
                && ! str_contains($body, $classroom->teacher->email);
        });
        $this->assertDatabaseCount('quizzes', 0);
    }

    public function test_generated_questions_are_added_after_the_ones_already_written(): void
    {
        $this->connectAssistant(['questions' => [$this->question('Pergunta da IA')]]);
        $classroom = Classroom::factory()->create();

        Livewire::actingAs($classroom->teacher)->test(GameEditor::class, ['classroom' => $classroom])
            ->set('questions.0.prompt', 'Pergunta do professor')
            ->set('aiPrompt', 'Frações')
            ->call('generateWithAi')
            ->assertCount('questions', 2)
            ->assertSet('questions.0.prompt', 'Pergunta do professor')
            ->assertSet('questions.1.prompt', 'Pergunta da IA');

        $this->assertDatabaseCount('question_games', 0);
    }

    public function test_lesson_file_text_is_sent_as_material(): void
    {
        $this->connectAssistant(['questions' => [$this->question('Sobre a aula')]]);
        $classroom = Classroom::factory()->create();
        $lesson = 'O atributo href indica o destino do link criado pela tag a. ';

        foreach ([
            UploadedFile::fake()->createWithContent('aula.txt', str_repeat($lesson, 3)),
            UploadedFile::fake()->createWithContent('aula.docx', $this->wordFile(str_repeat($lesson, 3))),
        ] as $file) {
            Livewire::actingAs($classroom->teacher)->test(QuizEditor::class, ['classroom' => $classroom])
                ->set('aiFile', $file)
                ->call('generateWithAi')
                ->assertHasNoErrors()
                ->assertSet('aiFile', null)
                ->assertSet('questions.0.prompt', 'Sobre a aula');
        }

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request) => str_contains($request['input'][0]['content'][1]['text'], 'O atributo href indica o destino')
            && ! str_contains($request['input'][0]['content'][1]['text'], '<w:t>'));
    }

    public function test_pdf_lesson_file_goes_to_the_model_as_a_file(): void
    {
        $this->connectAssistant(['questions' => [$this->question('Sobre o PDF')]]);
        $classroom = Classroom::factory()->create();

        Livewire::actingAs($classroom->teacher)->test(QuizEditor::class, ['classroom' => $classroom])
            ->set('aiFile', UploadedFile::fake()->createWithContent('aula.pdf', "%PDF-1.4\nconteúdo da aula"))
            ->call('generateWithAi')
            ->assertHasNoErrors();

        Http::assertSent(fn (Request $request) => $request['input'][0]['content'][1]['type'] === 'input_file'
            && str_starts_with($request['input'][0]['content'][1]['file_data'], 'data:application/pdf;base64,'));
    }

    public function test_unreadable_or_unsupported_files_are_refused_before_calling_the_model(): void
    {
        $this->connectAssistant(['questions' => [$this->question('Não deveria chegar')]]);
        $classroom = Classroom::factory()->create();
        $editor = fn () => Livewire::actingAs($classroom->teacher)->test(QuizEditor::class, ['classroom' => $classroom]);

        $editor()->set('aiFile', UploadedFile::fake()->createWithContent('aula.exe', 'MZ'))
            ->call('generateWithAi')->assertHasErrors(['aiFile']);

        $editor()->set('aiFile', UploadedFile::fake()->createWithContent('aula.pdf', '<html>não é pdf</html>'))
            ->call('generateWithAi')->assertSee('Esse arquivo não parece ser um PDF válido.');

        $editor()->set('aiFile', UploadedFile::fake()->createWithContent('aula.docx', 'não é um zip'))
            ->call('generateWithAi')->assertSee('Não consegui abrir esse arquivo.');

        $editor()->call('generateWithAi')->assertHasErrors(['aiPrompt'])->assertSee('Descreva o assunto ou envie o arquivo da aula.');

        Http::assertNothingSent();
    }

    public function test_provider_failure_shows_a_friendly_message_without_leaking_details(): void
    {
        config(['services.openai.key' => 'chave-de-teste']);
        Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'Incorrect API key provided: chave-de-teste', 'code' => 'invalid_api_key']], 401)]);
        $classroom = Classroom::factory()->create();

        Livewire::actingAs($classroom->teacher)->test(QuizEditor::class, ['classroom' => $classroom])
            ->set('aiPrompt', 'HTML')
            ->call('generateWithAi')
            ->assertHasErrors(['aiPrompt'])
            ->assertSee('A chave da IA foi recusada. Avise a administração.')
            ->assertDontSee('chave-de-teste')
            ->assertCount('questions', 1)
            ->assertSet('questions.0.prompt', '');
    }

    public function test_each_teacher_has_an_hourly_limit(): void
    {
        $this->connectAssistant(['questions' => [$this->question('Pergunta')]]);
        $classroom = Classroom::factory()->create();

        foreach (range(1, AssistantQuota::PER_HOUR) as $use) {
            AssistantQuota::spend($classroom->teacher);
        }

        Livewire::actingAs($classroom->teacher)->test(QuizEditor::class, ['classroom' => $classroom])
            ->set('aiPrompt', 'HTML')
            ->call('generateWithAi')
            ->assertSee('Você usou a IA muitas vezes na última hora.');

        Http::assertNothingSent();
    }

    /**
     * @param  array<string, mixed>  $answer
     */
    private function connectAssistant(array $answer): void
    {
        config(['services.openai.key' => 'chave-de-teste', 'services.openai.model' => 'modelo-de-teste']);

        Http::fake(['api.openai.com/*' => Http::response([
            'status' => 'completed',
            'output' => [
                ['type' => 'reasoning', 'summary' => []],
                ['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode($answer)]]],
            ],
        ])]);
    }

    /**
     * @return array{prompt: string, options: list<string>, correct: int, explanation: string}
     */
    private function question(string $prompt): array
    {
        return ['prompt' => $prompt, 'options' => ['<link>', '<a>', '<href>', '<url>'], 'correct' => 1, 'explanation' => 'A tag a cria links.'];
    }

    private function wordFile(string $text): string
    {
        $path = tempnam(sys_get_temp_dir(), 'docx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('word/document.xml', "<w:document><w:body><w:p><w:r><w:t>{$text}</w:t></w:r></w:p></w:body></w:document>");
        $zip->addFromString('docProps/core.xml', '<cp:coreProperties><dc:creator>Nome do Autor</dc:creator></cp:coreProperties>');
        $zip->close();

        $bytes = (string) file_get_contents($path);
        unlink($path);

        return $bytes;
    }
}
