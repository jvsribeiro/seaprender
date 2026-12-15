<?php

namespace Tests\Feature\Forms;

use App\Actions\Users\DeleteUser;
use App\Livewire\Forms\Editor;
use App\Livewire\Forms\Index;
use App\Livewire\Forms\Respond;
use App\Livewire\Forms\Results;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Form;
use App\Models\FormResponse;
use App\Models\User;
use App\Support\FormFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class FileAnswerTest extends TestCase
{
    use RefreshDatabase;

    private const WORD = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_teacher_asks_for_a_file_in_the_editor(): void
    {
        $classroom = Classroom::factory()->create();

        Livewire::actingAs($classroom->teacher)->test(Editor::class, ['classroom' => $classroom])
            ->set('title', 'Entrega do projeto')
            ->set('questions.0.type', 'file')
            ->assertSee('O aluno escolhe um arquivo do celular ou do computador')
            ->assertDontSee('Adicionar alternativa')
            ->set('questions.0.prompt', 'Mande a foto do cartaz.')
            ->call('saveAndPublish')
            ->assertHasNoErrors();

        $this->assertSame(
            [['type' => 'file', 'prompt' => 'Mande a foto do cartaz.', 'required' => true, 'options' => []]],
            Form::sole()->questions,
        );
    }

    public function test_student_sends_a_file_and_the_teacher_downloads_it(): void
    {
        $form = Form::factory()->published()->askingForFile()->create();
        $student = $this->studentOf($form);

        Livewire::actingAs($student)->test(Respond::class, ['form' => $form])
            ->set('files.0', UploadedFile::fake()->create('Trabalho de HTML.docx', 120, self::WORD))
            ->assertHasNoErrors()
            ->assertSee('Trabalho de HTML.docx')
            ->assertSee('está pronto')
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSee('Respostas enviadas')
            ->assertSee('Trabalho de HTML.docx');

        $response = FormResponse::sole();
        $file = $response->fileAt(0);

        $this->assertSame(['Trabalho de HTML.docx', 120 * 1024], [$file['name'], $file['size']]);
        $this->assertStringStartsWith("classrooms/{$form->classroom_id}/forms/{$form->id}/", $file['path']);
        Storage::disk('local')->assertExists($file['path']);

        $this->actingAs($form->classroom->teacher)->get(route('forms.file', [$form, $response, 0]))
            ->assertOk()
            ->assertDownload('Trabalho de HTML.docx')
            ->assertHeader('Content-Type', self::WORD);
    }

    #[TestWith(['foto.png', 'image/png', 'inline'])]
    #[TestWith(['foto.JPG', 'image/jpeg', 'inline'])]
    #[TestWith(['foto.jpeg', 'image/jpeg', 'inline'])]
    #[TestWith(['foto.webp', 'image/webp', 'inline'])]
    #[TestWith(['foto.gif', 'image/gif', 'inline'])]
    #[TestWith(['resumo.pdf', 'application/pdf', 'inline'])]
    #[TestWith(['trabalho.doc', 'application/msword', 'attachment'])]
    #[TestWith(['trabalho.docx', 'application/zip', 'attachment'])]
    #[TestWith(['slides.ppt', 'application/x-ole-storage', 'attachment'])]
    #[TestWith(['slides.pptx', 'application/vnd.openxmlformats-officedocument.presentationml.presentation', 'attachment'])]
    public function test_image_pdf_word_and_powerpoint_are_accepted(string $name, string $type, string $disposition): void
    {
        $form = Form::factory()->published()->askingForFile()->create();
        $student = $this->studentOf($form);

        Livewire::actingAs($student)->test(Respond::class, ['form' => $form])
            ->set('files.0', UploadedFile::fake()->create($name, 20, $type))
            ->call('submit')
            ->assertHasNoErrors();

        $opened = $this->actingAs($student)->get(route('forms.file', [$form, FormResponse::sole(), 0]))->assertOk();

        $this->assertStringStartsWith($disposition, (string) $opened->headers->get('Content-Disposition'));
    }

    #[TestWith(['programa.exe', 'application/x-dosexec'])]
    #[TestWith(['desenho.svg', 'image/svg+xml'])]
    #[TestWith(['pagina.html', 'text/html'])]
    #[TestWith(['pagina.pdf', 'text/html'])]
    #[TestWith(['programa.jpg', 'application/x-dosexec'])]
    #[TestWith(['planilha.xlsx', 'application/zip'])]
    #[TestWith(['sem-extensao', 'application/pdf'])]
    public function test_other_kinds_of_file_are_refused(string $name, string $type): void
    {
        $form = Form::factory()->published()->askingForFile()->create();

        Livewire::actingAs($this->studentOf($form))->test(Respond::class, ['form' => $form])
            ->set('files.0', UploadedFile::fake()->create($name, 20, $type))
            ->assertHasErrors('files.0')
            ->assertSee('Envie uma imagem (PNG, JPG, GIF ou WEBP), um PDF, um Word ou um PowerPoint.')
            ->assertSet('files.0', null)
            ->assertDispatched('file-refused', index: 0)
            ->call('submit')
            ->assertHasErrors('answers.0');

        $this->assertDatabaseCount('form_responses', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('classrooms'));
    }

    public function test_content_decides_the_type_of_the_file_and_not_only_its_name(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'form');
        file_put_contents($path, '<!doctype html><html><body><script>alert(1)</script></body></html>');

        $problem = FormFile::problem(new UploadedFile($path, 'resumo.pdf', 'application/pdf', null, true));
        unlink($path);

        $this->assertSame('Envie uma imagem (PNG, JPG, GIF ou WEBP), um PDF, um Word ou um PowerPoint.', $problem);
    }

    public function test_file_over_the_limit_is_refused(): void
    {
        $form = Form::factory()->published()->askingForFile()->create();

        Livewire::actingAs($this->studentOf($form))->test(Respond::class, ['form' => $form])
            ->set('files.0', UploadedFile::fake()->create('foto.png', FormFile::maxKilobytes() + 1, 'image/png'))
            ->assertHasErrors('files.0')
            ->assertSee('O arquivo pode ter até '.FormFile::limit().'.')
            ->assertSet('files.0', null);
    }

    public function test_failed_file_storage_keeps_no_response_points_or_previous_files(): void
    {
        $question = ['type' => 'file', 'prompt' => 'Envie o seu trabalho.', 'required' => true, 'options' => []];
        $form = Form::factory()->published()->create(['questions' => [$question, $question], 'points' => 10]);
        $student = $this->studentOf($form);
        $first = UploadedFile::fake()->create('primeiro.pdf', 20, 'application/pdf');
        $second = UploadedFile::fake()->create('segundo.pdf', 20, 'application/pdf');
        $directory = "classrooms/{$form->classroom_id}/forms/{$form->id}";
        $component = Livewire::actingAs($student)->test(Respond::class, ['form' => $form])
            ->set('files.0', $first)
            ->set('files.1', $second)
            ->assertHasNoErrors();
        Storage::disk('local')->makeDirectory($directory.'/'.$second->hashName());

        $component->call('submit')
            ->assertHasErrors('answers')
            ->assertSee('Não deu para guardar o arquivo. Tente enviar de novo.')
            ->assertNotDispatched('points-earned');

        $this->assertDatabaseCount('form_responses', 0);
        $this->assertDatabaseCount('classroom_point_entries', 0);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'form.answered', 'classroom_id' => $form->classroom_id]);
        $this->assertSame([], Storage::disk('local')->allFiles($directory));
    }

    public function test_required_file_is_asked_for_and_an_optional_one_can_stay_empty(): void
    {
        $required = Form::factory()->published()->askingForFile()->create();
        $optional = Form::factory()->published()->askingForFile(required: false)->create();

        Livewire::actingAs($this->studentOf($required))->test(Respond::class, ['form' => $required])
            ->call('submit')
            ->assertHasErrors('answers.0')
            ->assertSee('Responda a pergunta 1.');

        Livewire::actingAs($this->studentOf($optional))->test(Respond::class, ['form' => $optional])
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSee('Você deixou esta pergunta sem arquivo.');

        $this->assertSame([null], FormResponse::sole()->answers);
    }

    public function test_student_takes_the_file_back_before_sending(): void
    {
        $form = Form::factory()->published()->askingForFile()->create();

        Livewire::actingAs($this->studentOf($form))->test(Respond::class, ['form' => $form])
            ->set('files.0', UploadedFile::fake()->create('errado.pdf', 20, 'application/pdf'))
            ->assertSee('errado.pdf')
            ->call('removeFile', 0)
            ->assertDontSee('errado.pdf')
            ->call('submit')
            ->assertHasErrors('answers.0');
    }

    public function test_sending_again_keeps_the_first_file(): void
    {
        $form = Form::factory()->published()->askingForFile()->create();
        $student = $this->studentOf($form);

        Livewire::actingAs($student)->test(Respond::class, ['form' => $form])
            ->set('files.0', UploadedFile::fake()->create('primeiro.pdf', 20, 'application/pdf'))
            ->call('submit')
            ->set('files.0', UploadedFile::fake()->create('segundo.pdf', 20, 'application/pdf'))
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertSame('primeiro.pdf', FormResponse::sole()->fileAt(0)['name']);
        $this->assertCount(1, Storage::disk('local')->allFiles('classrooms'));
    }

    public function test_only_the_student_who_sent_the_file_and_the_teacher_open_it(): void
    {
        $form = Form::factory()->published()->askingForFile()->create();
        $response = $this->responseWithFile($form);
        $link = route('forms.file', [$form, $response, 0]);

        $this->actingAs($response->user)->get($link)->assertOk();
        $this->actingAs($form->classroom->teacher)->get($link)->assertOk();

        $this->actingAs($this->studentOf($form))->get($link)->assertNotFound();
        $this->actingAs(Enrollment::factory()->create()->user)->get($link)->assertNotFound();
        $this->actingAs(User::factory()->teacher()->create())->get($link)->assertNotFound();
        $this->actingAs(User::factory()->admin()->create())->get($link)->assertNotFound();
    }

    public function test_visitor_is_sent_to_the_login_instead_of_the_file(): void
    {
        $response = FormResponse::factory()->create(['answers' => [['path' => 'classrooms/1/forms/1/a.pdf', 'name' => 'a.pdf', 'size' => 10]]]);

        $this->get(route('forms.file', [$response->form_id, $response, 0]))->assertRedirect(route('login'));
    }

    public function test_file_link_of_another_form_or_question_is_not_found(): void
    {
        $form = Form::factory()->published()->askingForFile()->create();
        $other = Form::factory()->published()->askingForFile()->for($form->classroom)->create();
        $response = $this->responseWithFile($form);

        $this->actingAs($form->classroom->teacher);

        $this->get(route('forms.file', [$other, $response, 0]))->assertNotFound();
        $this->get(route('forms.file', [$form, $response, 1]))->assertNotFound();
        $this->get(route('forms.file', [$form, FormResponse::factory()->for($form)->create(['answers' => [null]]), 0]))->assertNotFound();
    }

    public function test_teacher_finds_the_files_in_every_view_of_the_results(): void
    {
        $form = Form::factory()->published()->askingForFile()->create();
        $response = $this->responseWithFile($form, 'cartaz.png', 'image/png');
        $link = route('forms.file', [$form, $response, 0]);

        Livewire::actingAs($form->classroom->teacher)->test(Results::class, ['form' => $form])
            ->assertSeeHtmlInOrder([$response->user->name, 'cartaz.png', $link, 'Ver todos os arquivos (1)'])
            ->assertDontSeeHtml('<img src="'.$link.'"')
            ->call('openQuestion', 0)
            ->assertSeeHtmlInOrder([$response->user->name, '<img src="'.$link.'"', 'cartaz.png'])
            ->call('openStudent', $response->user_id)
            ->assertSeeHtmlInOrder(['<img src="'.$link.'"', 'cartaz.png']);
    }

    public function test_file_name_is_escaped_and_loses_what_would_break_the_download(): void
    {
        $form = Form::factory()->published()->askingForFile()->create();
        $student = $this->studentOf($form);

        Livewire::actingAs($student)->test(Respond::class, ['form' => $form])
            ->set('files.0', UploadedFile::fake()->create('<b>meu\\trabalho</b>.pdf', 20, 'application/pdf'))
            ->call('submit')
            ->assertHasNoErrors()
            ->assertDontSeeHtml('<b>meu');

        $response = FormResponse::sole();

        $this->assertDoesNotMatchRegularExpression('#[/\\\\]#', $response->fileAt(0)['name']);
        $this->actingAs($student)->get(route('forms.file', [$form, $response, 0]))->assertOk();
    }

    public function test_removing_the_form_removes_its_files(): void
    {
        $form = Form::factory()->published()->askingForFile()->create();
        $kept = $this->responseWithFile(Form::factory()->published()->askingForFile()->for($form->classroom)->create());
        $removed = $this->responseWithFile($form);

        Livewire::actingAs($form->classroom->teacher)->test(Index::class, ['classroom' => $form->classroom])
            ->call('remove', $form->id);

        $this->assertModelMissing($form);
        Storage::disk('local')->assertMissing($removed->fileAt(0)['path']);
        Storage::disk('local')->assertExists($kept->fileAt(0)['path']);
    }

    public function test_deleting_a_student_removes_the_files_they_sent(): void
    {
        $form = Form::factory()->published()->askingForFile()->create();
        $removed = $this->responseWithFile($form);
        $kept = $this->responseWithFile($form);

        app(DeleteUser::class)->handle(User::factory()->admin()->create(), $removed->user);

        Storage::disk('local')->assertMissing($removed->fileAt(0)['path']);
        Storage::disk('local')->assertExists($kept->fileAt(0)['path']);
    }

    private function responseWithFile(Form $form, string $name = 'trabalho.pdf', string $type = 'application/pdf'): FormResponse
    {
        $student = $this->studentOf($form);

        Livewire::actingAs($student)->test(Respond::class, ['form' => $form])
            ->set('files.0', UploadedFile::fake()->create($name, 20, $type))
            ->call('submit')
            ->assertHasNoErrors();

        return $form->responses()->where('user_id', $student->id)->sole();
    }

    private function studentOf(Form $form): User
    {
        return Enrollment::factory()->for($form->classroom)->create()->user;
    }
}
