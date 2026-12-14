<?php

namespace Tests\Feature\Forms;

use App\Actions\Forms\SubmitFormResponse;
use App\Enums\PointTiming;
use App\Livewire\Forms\Respond;
use App\Models\AuditLog;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Form;
use App\Models\FormResponse;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class RespondTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The form of the factory asks: a required choice, an optional multiple choice,
     * a required short text and an optional long text.
     */
    public function test_student_answers_once_and_earns_the_points_once(): void
    {
        $form = Form::factory()->published()->create();
        $student = $this->studentOf($form);

        $component = $this->answer($student, $form, [1, [2, 0], 'Linguagem de marcação', ''], typedInShortText: 21)
            ->assertHasNoErrors()
            ->assertDispatched('toast', message: 'Respostas enviadas. Você ganhou 10 SenaCoins.');

        $component->set('answers', [0, [], 'Outra resposta', ''])->call('submit')->assertHasNoErrors();

        $response = FormResponse::sole();

        $this->assertSame($student->id, $response->user_id);
        $this->assertSame([1, [0, 2], 'Linguagem de marcação', null], $response->answers);
        $this->assertFalse($response->flagged);
        $this->assertDatabaseCount('classroom_point_entries', 1);
        $this->assertDatabaseHas('classroom_point_entries', ['classroom_id' => $form->classroom_id, 'user_id' => $student->id, 'amount' => 10]);
        $this->assertSame(1, AuditLog::query()->where('action', 'form.answered')->where('classroom_id', $form->classroom_id)->count());
    }

    public function test_form_that_pays_later_gives_no_points_when_the_student_sends_it(): void
    {
        $form = Form::factory()->published()->create(['points_timing' => PointTiming::Later]);

        $this->answer($this->studentOf($form), $form, [1, [2, 0], 'Linguagem de marcação', ''], typedInShortText: 21)
            ->assertHasNoErrors()
            ->assertDispatched('toast', message: 'Respostas enviadas. O professor dá os SenaCoins depois de ler.');

        $this->assertDatabaseCount('form_responses', 1);
        $this->assertDatabaseCount('classroom_point_entries', 0);
    }

    public function test_student_opens_a_published_form(): void
    {
        $form = Form::factory()->published()->create(['title' => 'Revisão de HTML']);

        $this->actingAs($this->studentOf($form))->get(route('forms.show', $form))
            ->assertOk()
            ->assertSeeInOrder(['Revisão de HTML', 'Qual tag cria um link?', 'Enviar respostas']);
    }

    public function test_required_question_without_answer_is_rejected(): void
    {
        $form = Form::factory()->published()->create();

        $this->answer($this->studentOf($form), $form, [null, [], '   ', ''])
            ->assertHasErrors(['answers.0', 'answers.2'])
            ->assertHasNoErrors(['answers.1', 'answers.3'])
            ->assertSee('Responda a pergunta 1.');

        $this->assertDatabaseCount('form_responses', 0);
    }

    public function test_option_that_does_not_exist_is_rejected(): void
    {
        $form = Form::factory()->published()->create();

        $this->answer($this->studentOf($form), $form, [7, [0, 9], 'Linguagem de marcação', ''])
            ->assertHasErrors(['answers.0', 'answers.1.1'])
            ->assertSee('Escolha uma alternativa que exista na pergunta 1.');

        $this->assertDatabaseCount('form_responses', 0);
    }

    public function test_text_longer_than_the_limit_is_rejected(): void
    {
        $form = Form::factory()->published()->create();

        $this->answer($this->studentOf($form), $form, [0, [], str_repeat('a', 501), str_repeat('b', 5001)])
            ->assertHasErrors(['answers.2', 'answers.3'])
            ->assertSee('A resposta da pergunta 3 aceita até 500 caracteres.');

        $this->assertDatabaseCount('form_responses', 0);
    }

    public function test_answer_with_a_blocked_paste_attempt_is_flagged(): void
    {
        $form = Form::factory()->published()->create();

        $this->answer($this->studentOf($form), $form, [0, [], 'Linguagem de marcação', ''], typedInShortText: 21, blockedInShortText: 1)
            ->assertHasNoErrors();

        $this->assertTrue(FormResponse::sole()->flagged);
    }

    public function test_text_much_longer_than_what_was_typed_is_flagged(): void
    {
        $form = Form::factory()->published()->create();

        $this->answer($this->studentOf($form), $form, [0, [], 'Linguagem de marcação de hipertexto', ''], typedInShortText: 3)
            ->assertHasNoErrors();

        $this->assertTrue(FormResponse::sole()->flagged);
    }

    public function test_form_that_allows_pasting_keeps_no_typing_counters_and_flags_nothing(): void
    {
        $form = Form::factory()->published()->allowingPaste()->create();

        $this->answer($this->studentOf($form), $form, [0, [], 'Linguagem de marcação de hipertexto', ''], typedInShortText: 0, blockedInShortText: 3)
            ->assertHasNoErrors();

        $response = FormResponse::sole();

        $this->assertFalse($response->flagged);
        $this->assertNull($response->typing);
        $this->assertNull($response->pasteSignalFor(2));
    }

    public function test_text_field_blocks_pasting_unless_the_form_allows_it(): void
    {
        $blocked = Form::factory()->published()->create();
        $allowed = Form::factory()->published()->allowingPaste()->create();

        Livewire::actingAs($this->studentOf($blocked))->test(Respond::class, ['form' => $blocked])
            ->assertSeeHtml('x-data="typedOnly(2)"')
            ->assertSee('Só texto digitado: colar, copiar e arrastar ficam bloqueados.');

        Livewire::actingAs($this->studentOf($allowed))->test(Respond::class, ['form' => $allowed])
            ->assertSeeHtml('x-data="freeText"')
            ->assertDontSeeHtml('typedOnly')
            ->assertSee('Neste formulário o professor liberou copiar e colar nos campos de texto.')
            ->assertSee('Você pode digitar ou colar o texto.');
    }

    public function test_archived_classroom_blocks_answers(): void
    {
        $form = Form::factory()->published()->for(Classroom::factory()->archived())->create();

        $this->answer($this->studentOf($form), $form, [0, [], 'Linguagem de marcação', ''], typedInShortText: 21)
            ->assertHasErrors(['answers'])
            ->assertSee('A turma foi encerrada e este formulário não recebe mais respostas.')
            ->assertDontSee('Enviar respostas');

        $this->assertDatabaseCount('form_responses', 0);
        $this->assertDatabaseCount('classroom_point_entries', 0);
    }

    public function test_closed_form_blocks_new_answers(): void
    {
        $form = Form::factory()->closed()->create();

        $this->answer($this->studentOf($form), $form, [0, [], 'Linguagem de marcação', ''], typedInShortText: 21)
            ->assertHasErrors(['answers'])
            ->assertSee('Este formulário foi encerrado e não recebe mais respostas.');

        $this->assertDatabaseCount('form_responses', 0);
    }

    public function test_student_of_another_classroom_gets_404(): void
    {
        $form = Form::factory()->published()->create();
        $outsider = Enrollment::factory()->create()->user;

        $this->actingAs($outsider)->get(route('forms.show', $form))->assertNotFound();
    }

    public function test_submitting_for_a_form_of_another_classroom_is_refused(): void
    {
        $form = Form::factory()->published()->create();
        $outsider = Enrollment::factory()->create()->user;

        try {
            app(SubmitFormResponse::class)->handle($outsider, $form, [0, [], 'Linguagem de marcação', '']);
            $this->fail('The answer of a student of another classroom was accepted.');
        } catch (AuthorizationException $exception) {
            $this->assertSame(404, $exception->status());
        }

        $this->assertDatabaseCount('form_responses', 0);
    }

    public function test_teacher_preview_has_no_submit_button_and_cannot_answer(): void
    {
        $form = Form::factory()->published()->create();

        Livewire::actingAs($form->classroom->teacher)->test(Respond::class, ['form' => $form])
            ->assertSee('Esta é a visão do professor.')
            ->assertDontSee('Enviar respostas')
            ->call('submit')
            ->assertForbidden();

        $this->assertDatabaseCount('form_responses', 0);
    }

    public function test_student_sees_the_sent_answers_instead_of_the_fields(): void
    {
        $form = Form::factory()->published()->create();
        $student = $this->studentOf($form);
        FormResponse::factory()->for($form)->for($student)->create();

        Livewire::actingAs($student)->test(Respond::class, ['form' => $form])
            ->assertSee('Respostas enviadas')
            ->assertSee('Linguagem de marcação de hipertexto')
            ->assertDontSee('Enviar respostas');
    }

    public function test_option_text_is_escaped_on_the_answering_screen(): void
    {
        $form = Form::factory()->published()->create();

        Livewire::actingAs($this->studentOf($form))->test(Respond::class, ['form' => $form])
            ->assertSee('<href>')
            ->assertDontSee('<href>', false);
    }

    private function studentOf(Form $form): User
    {
        return Enrollment::factory()->for($form->classroom)->create()->user;
    }

    /**
     * Send the answers the way the browser does, with the typing counters of the short text question.
     *
     * @param  list<mixed>  $answers
     */
    private function answer(User $student, Form $form, array $answers, int $typedInShortText = 0, int $blockedInShortText = 0): Testable
    {
        return Livewire::actingAs($student)->test(Respond::class, ['form' => $form])
            ->set('answers', $answers)
            ->set('typing.2', ['typed' => $typedInShortText, 'blocked' => $blockedInShortText])
            ->call('submit');
    }
}
