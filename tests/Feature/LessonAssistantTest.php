<?php

namespace Tests\Feature;

use App\Enums\PostType;
use App\Livewire\Classrooms\Feed;
use App\Livewire\Classrooms\ReviewCardsEditor;
use App\Livewire\QuestionGames\Editor as GameEditor;
use App\Livewire\Quizzes\Editor as QuizEditor;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Post;
use App\Support\Ai\AssistantQuota;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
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

        Livewire::actingAs($classroom->teacher)->test(Feed::class, ['classroom' => $classroom])
            ->assertDontSee('Post com IA a partir de arquivo')
            ->call('compose', true)
            ->assertDontSee('Escrever o post com IA')
            ->call('draftFromFile')
            ->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_teacher_gets_a_mural_post_drafted_from_the_lesson_file_and_publishes_it_with_the_file(): void
    {
        Storage::fake('local');
        $this->connectAssistant(['title' => 'Links em HTML', 'body' => "Olá, turma!\n1. A tag a cria links.\n2. O href diz o destino."]);
        $classroom = Classroom::factory()->create();
        $lesson = 'O atributo href indica o destino do link criado pela tag a. ';

        $feed = Livewire::actingAs($classroom->teacher)->test(Feed::class, ['classroom' => $classroom])
            ->call('compose', true)
            ->assertSee('Post com IA a partir de um arquivo')
            ->call('draftFromFile')->assertHasErrors(['attachment' => 'required'])
            ->set('title', 'Meu título')
            ->set('attachment', UploadedFile::fake()->createWithContent('aula.docx', $this->wordFile(str_repeat($lesson, 3))))
            ->set('aiPostPrompt', 'Lembrar de ler antes da aula')
            ->call('draftFromFile')->assertHasNoErrors()
            ->assertSet('title', 'Links em HTML')
            ->assertSet('body', "Olá, turma!\n1. A tag a cria links.\n2. O href diz o destino.")
            ->call('undoEnrich')
            ->assertSet('title', 'Meu título')
            ->assertSet('body', '');

        Http::assertSent(fn (Request $request) => $request['text']['format']['name'] === 'publicacao_do_material'
            && str_contains($request['input'][0]['content'][0]['text'], 'Lembrar de ler antes da aula')
            && str_contains($request['input'][0]['content'][1]['text'], 'O atributo href indica o destino'));
        $this->assertDatabaseCount('posts', 0);

        $feed->call('draftFromFile')->call('publish')->assertHasNoErrors();

        $post = Post::sole();
        $this->assertSame('Links em HTML', $post->title);
        $this->assertSame('aula.docx', $post->file_name);
        Storage::disk('local')->assertExists($post->file_path);
        $this->assertDatabaseHas('audit_logs', ['action' => 'classroom.ai_used', 'classroom_id' => $classroom->id]);
        Http::assertSentCount(2);
    }

    public function test_ai_post_refuses_files_it_cannot_read_and_anyone_but_the_teacher(): void
    {
        $this->connectAssistant(['title' => 'Não deveria chegar', 'body' => 'Nada']);
        $classroom = Classroom::factory()->create();
        $student = Enrollment::factory()->for($classroom)->create()->user;

        Livewire::actingAs($classroom->teacher)->test(Feed::class, ['classroom' => $classroom])
            ->call('compose', true)
            ->set('attachment', UploadedFile::fake()->image('quadro.png'))
            ->call('draftFromFile')->assertHasErrors(['attachment' => 'extensions'])
            ->set('attachment', UploadedFile::fake()->createWithContent('aula.pdf', '<html>não é pdf</html>'))
            ->call('draftFromFile')->assertSee('Esse arquivo não parece ser um PDF válido.')
            ->assertSet('title', '');

        Livewire::actingAs($student)->test(Feed::class, ['classroom' => $classroom])
            ->assertDontSee('Post com IA a partir de arquivo')
            ->call('compose', true)->assertForbidden();
        Livewire::actingAs($student)->test(Feed::class, ['classroom' => $classroom])
            ->call('draftFromFile')->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_teacher_gets_a_study_tip_from_what_they_say_about_the_subject_and_publishes_it(): void
    {
        $this->connectAssistant($this->tip());
        $classroom = Classroom::factory()->create();
        $student = Enrollment::factory()->for($classroom)->create()->user;
        $body = "O href diz para onde o link leva.\n\nPara lembrar:\n1. A tag a cria o link.\n2. O href guarda o destino.\n\nExemplo: o menu do site usa links internos.\n\nAgora é com você: qual link leva para outro site?";

        Livewire::actingAs($classroom->teacher)->test(Feed::class, ['classroom' => $classroom])
            ->call('composeTip')
            ->assertSet('type', 'tip')
            ->assertSet('countsAsActivity', false)
            ->assertSee('Sobre o que é a dica?')
            ->set('title', 'Meu título')
            ->set('tipSubject', 'A turma confunde link interno com externo')
            ->call('draftTip')
            ->assertHasNoErrors()
            ->assertSet('title', 'Links sem mistério')
            ->assertSet('body', $body)
            ->call('undoEnrich')
            ->assertSet('title', 'Meu título')
            ->assertSet('body', '')
            ->call('draftTip')
            ->call('publish')
            ->assertHasNoErrors()
            ->assertSet('tipSubject', '');

        $post = Post::sole();
        $this->assertSame([PostType::Tip, 'Links sem mistério', $body, false], [$post->type, $post->title, $post->body, $post->counts_as_activity]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'classroom.ai_used', 'classroom_id' => $classroom->id]);

        Http::assertSentCount(2);
        Http::assertSent(function (Request $request) use ($student): bool {
            $sent = json_encode($request->data(), JSON_UNESCAPED_UNICODE);

            return $request['text']['format']['name'] === 'dica_da_materia'
                && str_contains($sent, 'A turma confunde link interno com externo')
                && ! str_contains($sent, $student->name)
                && ! str_contains($sent, $student->email);
        });

        Livewire::actingAs($student)->test(Feed::class, ['classroom' => $classroom])
            ->assertSeeInOrder(['Dica da matéria', 'Links sem mistério', 'A tag a cria o link.'])
            ->assertDontSee('Conta como atividade');
    }

    public function test_study_tip_comes_from_the_lesson_file_and_the_file_stays_with_the_teacher(): void
    {
        Storage::fake('local');
        $this->connectAssistant($this->tip());
        $classroom = Classroom::factory()->create();
        $lesson = 'O atributo href indica o destino do link criado pela tag a. ';

        Livewire::actingAs($classroom->teacher)->test(Feed::class, ['classroom' => $classroom])
            ->call('composeTip')
            ->call('draftTip')->assertHasErrors('tipSubject')->assertSee('Fale sobre o assunto ou escolha o arquivo da aula.')
            ->set('tipFile', UploadedFile::fake()->createWithContent('gabarito.docx', $this->wordFile(str_repeat($lesson, 3))))
            ->assertSeeHtmlInOrder(['A IA vai ler', 'gabarito.docx'])
            ->call('draftTip')
            ->assertHasNoErrors()
            ->assertSet('title', 'Links sem mistério')
            ->call('publish')
            ->assertHasNoErrors()
            ->assertSet('tipFile', null);

        $this->assertNull(Post::sole()->file_path);
        $this->assertSame([], Storage::disk('local')->allFiles('classrooms'));
        Http::assertSent(fn (Request $request): bool => str_contains($request['input'][0]['content'][1]['text'], 'O atributo href indica o destino'));
    }

    public function test_study_tip_refuses_files_the_ai_cannot_read_and_anyone_but_the_teacher(): void
    {
        $this->connectAssistant($this->tip());
        $classroom = Classroom::factory()->create();
        $student = Enrollment::factory()->for($classroom)->create()->user;

        Livewire::actingAs($classroom->teacher)->test(Feed::class, ['classroom' => $classroom])
            ->call('composeTip')
            ->set('tipFile', UploadedFile::fake()->image('quadro.png'))
            ->call('draftTip')->assertHasErrors(['tipFile' => 'extensions'])
            ->call('removeTipFile')->assertDontSee('quadro.png')
            ->set('tipFile', UploadedFile::fake()->createWithContent('aula.pdf', '<html>não é pdf</html>'))
            ->call('draftTip')->assertSee('Esse arquivo não parece ser um PDF válido.');

        Livewire::actingAs($student)->test(Feed::class, ['classroom' => $classroom])
            ->assertDontSee('Dica da matéria com IA')
            ->call('composeTip')->assertForbidden();
        Livewire::actingAs($student)->test(Feed::class, ['classroom' => $classroom])
            ->call('draftTip')->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_incomplete_study_tip_is_not_used(): void
    {
        $this->connectAssistant([...$this->tip(), 'points' => []]);
        $classroom = Classroom::factory()->create();

        Livewire::actingAs($classroom->teacher)->test(Feed::class, ['classroom' => $classroom])
            ->call('composeTip')
            ->set('tipSubject', 'Links')
            ->call('draftTip')
            ->assertHasErrors('tip')
            ->assertSee('A IA não conseguiu escrever a dica.')
            ->assertSet('title', '');
    }

    public function test_teacher_writes_a_study_tip_by_hand_while_the_ai_is_off(): void
    {
        Http::fake();
        $classroom = Classroom::factory()->create();

        Livewire::actingAs($classroom->teacher)->test(Feed::class, ['classroom' => $classroom])
            ->assertDontSee('Dica da matéria com IA')
            ->call('compose')
            ->set('type', 'tip')
            ->assertDontSee('Sobre o que é a dica?')
            ->set('title', 'Dica de links')
            ->set('body', 'O href guarda o destino.')
            ->call('publish')
            ->assertHasNoErrors();

        $this->assertSame(PostType::Tip, Post::sole()->type);
        Livewire::actingAs($classroom->teacher)->test(Feed::class, ['classroom' => $classroom])->call('draftTip')->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_ai_cards_join_the_ones_the_teacher_already_wrote_and_nothing_is_published(): void
    {
        $this->connectAssistant(['cards' => [
            ['front' => "O que guarda\no href?", 'back' => 'O destino do link.'],
            ['front' => 'o que guarda o href?', 'back' => 'Repetido.'],
            ['front' => 'Sem verso', 'back' => ' '],
            ['front' => 'O que faz a tag img?', 'back' => 'Mostra uma imagem.'],
        ]]);
        $classroom = Classroom::factory()->create();

        Livewire::actingAs($classroom->teacher)->test(ReviewCardsEditor::class, ['classroom' => $classroom])
            ->call('draftCards')->assertHasErrors('deckSubject')->assertSee('Fale sobre o assunto ou escolha o arquivo da aula.')
            ->set('cards.1', ['front' => 'O que faz a tag a?', 'back' => ''])
            ->set('deckSubject', 'Tags do HTML')->set('deckSize', '5')
            ->call('draftCards')->assertHasNoErrors()
            ->assertSet('deckSubject', '')
            ->assertSet('cards', [
                ['front' => 'O que faz a tag a?', 'back' => ''],
                ['front' => 'O que guarda o href?', 'back' => 'O destino do link.'],
                ['front' => 'O que faz a tag img?', 'back' => 'Mostra uma imagem.'],
            ]);

        $this->assertDatabaseEmpty('posts');
        Http::assertSent(fn (Request $request): bool => $request['text']['format']['name'] === 'cartoes_de_revisao'
            && str_contains($request['input'][0]['content'][0]['text'], "Assunto dos cartões: Tags do HTML\nQuantidade de cartões: 5"));
    }

    public function test_deck_stays_as_it_was_when_the_ai_sends_no_usable_card_or_is_off(): void
    {
        $this->connectAssistant(['cards' => [['front' => '', 'back' => 'Sem frente']]]);
        $classroom = Classroom::factory()->create();
        $deck = [['front' => 'O que faz a tag a?', 'back' => 'Cria um link.']];

        Livewire::actingAs($classroom->teacher)->test(ReviewCardsEditor::class, ['classroom' => $classroom])
            ->set('cards', $deck)->set('deckSubject', 'HTML')
            ->call('draftCards')->assertSee('A IA não devolveu cartões válidos.')->assertSet('cards', $deck);

        config(['services.openai.key' => null]);
        Livewire::actingAs($classroom->teacher)->test(ReviewCardsEditor::class, ['classroom' => $classroom])
            ->assertDontSee('Rascunho com IA')->call('draftCards')->assertNotFound();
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

    public function test_server_without_certificates_gets_a_message_for_the_administration(): void
    {
        config(['services.openai.key' => 'chave-de-teste']);
        Http::fake(fn () => throw new ConnectionException('cURL error 60: SSL certificate problem: unable to get local issuer certificate'));
        $classroom = Classroom::factory()->create();

        Livewire::actingAs($classroom->teacher)->test(QuizEditor::class, ['classroom' => $classroom])
            ->set('aiPrompt', 'Listas em HTML')
            ->call('generateWithAi')
            ->assertSee('O servidor não conseguiu abrir uma conexão segura com a IA. Avise a administração.');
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
     * Answer of the model for a study tip. The points come numbered, as models often write them.
     *
     * @return array{title: string, summary: string, points: list<string>, example: string, question: string}
     */
    private function tip(): array
    {
        return [
            'title' => 'Links sem mistério',
            'summary' => "O href diz\npara onde o link leva.",
            'points' => ['1. A tag a cria o link.', '- O href guarda o destino.'],
            'example' => 'o menu do site usa links internos.',
            'question' => 'qual link leva para outro site?',
        ];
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
