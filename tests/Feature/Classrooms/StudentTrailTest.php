<?php

namespace Tests\Feature\Classrooms;

use App\Enums\AptitudeLevel;
use App\Enums\ClassroomStatus;
use App\Enums\EnrollmentStatus;
use App\Livewire\Classrooms\StudentTrail;
use App\Models\Aptitude;
use App\Models\Assessment;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\FinalReview;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class StudentTrailTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_assesses_a_student_who_gets_a_notice(): void
    {
        $this->travelTo('2026-03-10 09:00:00');
        $classroom = Classroom::factory()->create();
        $ana = $this->enroll($classroom, 'Ana Lima');
        [$html, $css, $teamwork] = $this->aptitudes($classroom);

        $this->trail($classroom->teacher, $classroom, $ana)
            ->assertSee('Esta trilha ainda não começou')
            ->call('assess')
            ->assertSet('title', 'Ponto de partida')->assertSet('assessedOn', '2026-03-10')
            ->set('title', 'Página de receitas')->set('assessedOn', '2026-03-09')
            ->set("levels.{$html->id}", '2')->set("levels.{$css->id}", '1')
            ->set('comment', 'Montou os títulos certos.')->set('nextStep', 'Refazer a lista do cardápio.')
            ->call('saveAssessment')->assertHasNoErrors()
            ->assertSet('writing', '')
            ->assertDispatched('toast', message: 'Avaliação salva. O aluno recebe um aviso.')
            ->assertSeeHtmlInOrder(['Próximo passo combinado', 'Refazer a lista do cardápio.', 'O caminho até aqui', 'Página de receitas', '09/03/2026', 'Montou os títulos certos.']);

        $assessment = $classroom->assessments()->sole();
        $this->assertSame([$ana->id, $classroom->teacher_id, '2026-03-09'], [$assessment->user_id, $assessment->author_id, $assessment->assessed_on->toDateString()]);
        $this->assertEquals([$html->id => AptitudeLevel::WithHelp, $css->id => AptitudeLevel::NotYet], $assessment->levels());
        $this->assertDatabaseMissing('aptitude_assessment', ['aptitude_id' => $teamwork->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'trail.assessed', 'actor_id' => $classroom->teacher_id, 'classroom_id' => $classroom->id]);

        $notice = $ana->unreadNotifications()->sole()->data;
        $this->assertSame(['Nova avaliação na sua trilha', 'Página de receitas', "/turmas/{$classroom->id}?aba=trilha"], [$notice['title'], $notice['body'], $notice['url']]);
    }

    public function test_trail_shows_how_each_aptitude_moved_from_the_first_to_the_latest_assessment(): void
    {
        $classroom = Classroom::factory()->create();
        $ana = $this->enroll($classroom, 'Ana Lima');
        [$html, $css, $teamwork] = $this->aptitudes($classroom);
        // Written after the other one, but about an earlier day.
        Assessment::factory()->for($classroom)->for($ana, 'student')->rating($html, AptitudeLevel::OnTheirOwn)->rating($css, AptitudeLevel::WithHelp)
            ->rating($teamwork, AptitudeLevel::WithHelp)->create(['title' => 'Projeto em grupo', 'assessed_on' => '2026-03-20']);
        Assessment::factory()->for($classroom)->for($ana, 'student')->rating($html, AptitudeLevel::NotYet)->rating($css, AptitudeLevel::OnTheirOwn)
            ->create(['title' => 'Ponto de partida', 'assessed_on' => '2026-03-02']);

        $this->trail($ana, $classroom, $ana)
            ->assertViewHas('summary', ['aptitudes' => 3, 'seen' => 3, 'reached' => 1, 'improved' => 1])
            ->assertSeeInOrder(['Mapa de aptidões', 'Começou em 1 e subiu para 3.', 'Começou em 3 e hoje está em 2.', 'Vista em uma avaliação.'])
            ->assertSeeHtml('class="trail-outline-latest"')
            ->assertSeeInOrder(['Evolução', 'Ponto de partida', 'Projeto em grupo'])
            ->assertSeeInOrder(['O caminho até aqui', 'Ponto de partida', '02/03/2026', 'Projeto em grupo', '20/03/2026', 'subiu de 1', 'era 3', 'Relatório final']);
    }

    public function test_correction_asks_for_a_new_reading_without_a_new_notice(): void
    {
        $classroom = Classroom::factory()->create();
        $ana = $this->enroll($classroom, 'Ana Lima');
        [$html, $css] = $this->aptitudes($classroom);
        $assessment = Assessment::factory()->for($classroom)->for($ana, 'student')->acknowledged()->rating($html, AptitudeLevel::WithHelp)->create(['title' => 'Página de receitas']);

        $trail = $this->trail($classroom->teacher, $classroom, $ana)
            ->call('assess', $assessment->id)
            ->assertSee('Corrigir avaliação de Ana Lima')
            ->assertSet('title', 'Página de receitas')->assertSet("levels.{$html->id}", '2')->assertSet("levels.{$css->id}", '')
            ->call('saveAssessment')->assertHasNoErrors();

        $this->assertNotNull($assessment->refresh()->acknowledged_at, 'Salvar sem mudar nada mantém a confirmação.');

        $trail->call('assess', $assessment->id)->set("levels.{$html->id}", '3')
            ->call('saveAssessment')->assertHasNoErrors()
            ->assertDispatched('toast', message: 'Avaliação corrigida.');

        $this->assertNull($assessment->refresh()->acknowledged_at);
        $this->assertEquals([$html->id => AptitudeLevel::OnTheirOwn], $assessment->levels());
        $this->assertDatabaseCount('assessments', 1);
        $this->assertDatabaseEmpty('notifications');
        $this->assertDatabaseHas('audit_logs', ['action' => 'trail.assessment_updated']);
    }

    public function test_correction_keeps_the_level_of_an_aptitude_archived_since(): void
    {
        $classroom = Classroom::factory()->create();
        $ana = $this->enroll($classroom, 'Ana Lima');
        [$html] = $this->aptitudes($classroom);
        $archived = Aptitude::factory()->for($classroom)->archived()->create(['name' => 'Aptidão antiga']);
        $assessment = Assessment::factory()->for($classroom)->for($ana, 'student')->rating($archived, AptitudeLevel::WithHelp)->create();

        $this->trail($classroom->teacher, $classroom, $ana)
            ->call('assess')->assertDontSee('Na última vez: 2')->assertSetStrict('levels', array_fill_keys($classroom->aptitudes()->inUse()->pluck('id')->all(), ''))
            ->call('assess', $assessment->id)->assertSet("levels.{$archived->id}", '2')
            ->set("levels.{$html->id}", '1')
            ->call('saveAssessment')->assertHasNoErrors();

        $this->assertEquals([$html->id => AptitudeLevel::NotYet, $archived->id => AptitudeLevel::WithHelp], $assessment->refresh()->levels());
    }

    public function test_new_assessment_ignores_an_archived_aptitude_and_one_of_another_class(): void
    {
        $classroom = Classroom::factory()->create();
        $ana = $this->enroll($classroom, 'Ana Lima');
        $this->aptitudes($classroom);
        $archived = Aptitude::factory()->for($classroom)->archived()->create();
        $foreign = Aptitude::factory()->create();

        $this->trail($classroom->teacher, $classroom, $ana)->call('assess')
            ->set("levels.{$archived->id}", '3')->set("levels.{$foreign->id}", '3')
            ->call('saveAssessment')->assertHasErrors('levels')->assertSee('Marque o nível de pelo menos uma aptidão.');

        $this->assertDatabaseEmpty('assessments');
    }

    #[TestWith(['title', '', 'Preencha o campo o que foi avaliado.'], 'sem título')]
    #[TestWith(['assessedOn', '2026-03-11', 'A data não pode estar no futuro.'], 'data no futuro')]
    #[TestWith(['assessedOn', 'ontem', 'Informe uma data válida.'], 'data inválida')]
    #[TestWith(['levels.HTML', '5', 'nível'], 'nível que não existe')]
    public function test_assessment_is_refused(string $field, string $value, string $message): void
    {
        $this->travelTo('2026-03-10 09:00:00');
        $classroom = Classroom::factory()->create();
        $ana = $this->enroll($classroom, 'Ana Lima');
        [$html] = $this->aptitudes($classroom);
        $field = str_replace('HTML', (string) $html->id, $field);

        $this->trail($classroom->teacher, $classroom, $ana)->call('assess')
            ->set("levels.{$html->id}", '2')->set($field, $value)
            ->call('saveAssessment')->assertHasErrors($field)->assertSee($message);

        $this->assertDatabaseEmpty('assessments');
        $this->assertDatabaseEmpty('notifications');
    }

    public function test_teacher_removes_an_assessment_with_its_levels(): void
    {
        $classroom = Classroom::factory()->create();
        $ana = $this->enroll($classroom, 'Ana Lima');
        [$html] = $this->aptitudes($classroom);
        $assessment = Assessment::factory()->for($classroom)->for($ana, 'student')->rating($html, AptitudeLevel::WithHelp)->create();

        $this->trail($classroom->teacher, $classroom, $ana)
            ->call('removeAssessment', $assessment->id)->assertHasNoErrors()
            ->assertDispatched('toast', message: 'Avaliação apagada.')
            ->assertSee('Esta trilha ainda não começou');

        $this->assertModelMissing($assessment);
        $this->assertDatabaseEmpty('aptitude_assessment');
        $this->assertDatabaseHas('audit_logs', ['action' => 'trail.assessment_removed']);
    }

    public function test_final_review_closes_the_trail_until_the_teacher_reopens_it(): void
    {
        $classroom = Classroom::factory()->create();
        $ana = $this->enroll($classroom, 'Ana Lima');
        [$html] = $this->aptitudes($classroom);
        $assessment = Assessment::factory()->for($classroom)->for($ana, 'student')->rating($html, AptitudeLevel::OnTheirOwn)->create(['title' => 'Página de receitas']);

        $trail = $this->trail($classroom->teacher, $classroom, $ana)
            ->call('writeReview')
            ->call('saveReview')->assertHasErrors('opinion')->assertSee('Preencha o campo parecer final.')
            ->set('opinion', 'Ana monta uma página sem ajuda.')->set('nextStep', 'Aprender a publicar o site.')
            ->call('saveReview')->assertHasNoErrors()
            ->assertDispatched('toast', message: 'Relatório final salvo. O aluno já pode ver.')
            ->assertSeeHtmlInOrder(['Relatório final entregue', 'Ana monta uma página sem ajuda.', 'Para seguir em frente:', 'Aprender a publicar o site.'])
            ->assertDontSeeHtml('wire:click="assess"');

        $this->assertSame('Seu relatório final chegou', $ana->unreadNotifications()->sole()->data['title']);

        $trail->call('assess')->set("levels.{$html->id}", '1')->set('title', 'Fora de hora')
            ->call('saveAssessment')->assertHasErrors('levels');
        $trail->call('cancel')->call('removeAssessment', $assessment->id)->assertHasErrors("assessment.{$assessment->id}")
            ->assertSee('O relatório final já foi entregue. Reabra a trilha para mudar as avaliações.');
        $this->assertSame(['Página de receitas'], $classroom->assessments()->pluck('title')->all());

        $trail->call('reopen')->assertDispatched('toast', message: 'Trilha reaberta. O relatório voltou a ser parcial.')
            ->call('assess')->set("levels.{$html->id}", '4')->set('title', 'Projeto final')
            ->call('saveAssessment')->assertHasNoErrors();

        $this->assertDatabaseEmpty('final_reviews');
        $this->assertSame(['Página de receitas', 'Projeto final'], $classroom->assessments()->pluck('title')->all());
        $this->assertSame(
            ['trail.finished', 'trail.reopened', 'trail.assessed'],
            DB::table('audit_logs')->where('classroom_id', $classroom->id)->orderBy('id')->pluck('action')->all(),
        );
    }

    public function test_corrected_opinion_asks_for_a_new_reading_without_a_new_notice(): void
    {
        $classroom = Classroom::factory()->create();
        $ana = $this->enroll($classroom, 'Ana Lima');
        Assessment::factory()->for($classroom)->for($ana, 'student')->rating($this->aptitudes($classroom)[0], AptitudeLevel::OnTheirOwn)->create();
        $review = FinalReview::factory()->for($classroom)->for($ana, 'student')->create(['opinion' => 'Texto com erro.', 'acknowledged_at' => now()]);

        $this->trail($classroom->teacher, $classroom, $ana)
            ->call('writeReview')->assertSet('opinion', 'Texto com erro.')
            ->set('opinion', 'Texto certo.')->call('saveReview')->assertHasNoErrors();

        $this->assertSame('Texto certo.', $review->refresh()->opinion);
        $this->assertNull($review->acknowledged_at);
        $this->assertDatabaseEmpty('notifications');
    }

    public function test_final_review_needs_an_assessment(): void
    {
        $classroom = Classroom::factory()->create();
        $ana = $this->enroll($classroom, 'Ana Lima');
        $this->aptitudes($classroom);

        $this->trail($classroom->teacher, $classroom, $ana)
            ->assertDontSee('Escrever relatório final')
            ->call('writeReview')->set('opinion', 'Sem nenhuma avaliação.')
            ->call('saveReview')->assertHasErrors(['opinion' => 'Avalie o aluno pelo menos uma vez antes do relatório final.']);

        $this->assertDatabaseEmpty('final_reviews');
    }

    public function test_closed_class_takes_the_final_review_and_no_new_assessment(): void
    {
        $classroom = Classroom::factory()->archived()->create();
        $ana = $this->enroll($classroom, 'Ana Lima');
        [$html] = $this->aptitudes($classroom);
        $assessment = Assessment::factory()->for($classroom)->for($ana, 'student')->rating($html, AptitudeLevel::OnTheirOwn)->create();

        $trail = $this->trail($classroom->teacher, $classroom, $ana)
            ->assertSee('Turma encerrada: reabra para fazer novas avaliações.')
            ->assertDontSeeHtml('wire:click="assess"')
            ->call('assess')->set('title', 'Fora de hora')->set("levels.{$html->id}", '4')
            ->call('saveAssessment')->assertHasErrors('levels')
            ->call('cancel')->call('removeAssessment', $assessment->id)->assertHasErrors("assessment.{$assessment->id}");
        $trail->call('writeReview')->set('opinion', 'Terminou bem a turma.')->call('saveReview')->assertHasNoErrors();

        $this->assertDatabaseCount('assessments', 1);
        $this->assertDatabaseCount('final_reviews', 1);

        $this->trail($ana, $classroom, $ana)->call('acknowledgeReview', FinalReview::sole()->version())->assertHasNoErrors();
        $this->assertNotNull(FinalReview::sole()->acknowledged_at);
    }

    public function test_student_confirms_the_reading_of_their_own_feedback_once(): void
    {
        $this->travelTo('2026-03-10 09:00:00');
        $classroom = Classroom::factory()->create();
        $ana = $this->enroll($classroom, 'Ana Lima');
        [$html] = $this->aptitudes($classroom);
        $assessment = Assessment::factory()->for($classroom)->for($ana, 'student')->rating($html, AptitudeLevel::WithHelp)->create(['title' => 'Página de receitas']);
        $classmates = Assessment::factory()->for($classroom)->for($this->enroll($classroom, 'Bia Souza'), 'student')->rating($html, AptitudeLevel::WithHelp)->create();

        $trail = $this->trail($ana, $classroom, $ana)
            ->assertSee('Minha trilha')->assertSee('Ler a devolutiva nova')
            ->assertSeeHtml("acknowledge({$assessment->id}, '{$assessment->version()}')")
            ->call('acknowledge', $assessment->id, $assessment->version())
            ->assertDispatched('toast', message: 'Leitura confirmada.')
            ->assertSee('Lido em 10/03/2026')->assertDontSee('Ler a devolutiva nova');

        $this->travel(2)->days();
        $trail->call('acknowledge', $assessment->id, $assessment->version());

        $this->assertSame('2026-03-10 09:00:00', $assessment->refresh()->acknowledged_at->toDateTimeString());
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'trail.acknowledged')->count());

        $trail->call('acknowledge', $classmates->id, $classmates->version())->assertNotFound();
        $this->trail($classroom->teacher, $classroom, $ana)->call('acknowledge', $assessment->id, $assessment->version())->assertNotFound();
        $this->assertNull($classmates->refresh()->acknowledged_at);
    }

    public function test_keyboard_goes_on_from_the_part_of_the_trail_that_just_changed(): void
    {
        $classroom = Classroom::factory()->create();
        $ana = $this->enroll($classroom, 'Ana Lima');
        [$html] = $this->aptitudes($classroom);
        [$first, $second] = Assessment::factory()->for($classroom)->for($ana, 'student')->rating($html, AptitudeLevel::WithHelp)->count(2)->create();

        $teacher = $this->trail($classroom->teacher, $classroom, $ana)->call('assess')->call('cancel');
        $this->assertGoesOnFrom('trilha-do-aluno', $teacher);

        $teacher->call('assess', $first->id)->call('cancel');
        $this->assertGoesOnFrom("avaliacao-{$first->id}", $teacher);

        $teacher->call('assess', $first->id)->set('comment', 'Montou os títulos certos.')->call('saveAssessment');
        $this->assertGoesOnFrom("avaliacao-{$first->id}", $teacher);

        $teacher->call('removeAssessment', $second->id);
        $this->assertGoesOnFrom('caminho', $teacher);

        $teacher->call('writeReview')->set('opinion', 'Ana monta uma página sem ajuda.')->call('saveReview');
        $this->assertGoesOnFrom('relatorio-final', $teacher);

        $student = $this->trail($ana, $classroom, $ana)->call('acknowledge', $first->id, $first->refresh()->version());
        $this->assertGoesOnFrom("avaliacao-{$first->id}", $student);

        $student->call('acknowledgeReview', FinalReview::sole()->version());
        $this->assertGoesOnFrom('relatorio-final', $student);
    }

    /**
     * @param  array<string, string>  $changes
     */
    #[TestWith([['comment' => 'Precisa refazer a lista.']], 'comentário')]
    #[TestWith([['nextStep' => 'Refazer a lista.']], 'próximo passo')]
    #[TestWith([['levels.HTML' => '1']], 'nível')]
    public function test_student_never_confirms_a_text_that_changed_while_they_read_it(array $changes): void
    {
        $classroom = Classroom::factory()->create();
        $ana = $this->enroll($classroom, 'Ana Lima');
        [$html] = $this->aptitudes($classroom);
        $assessment = Assessment::factory()->for($classroom)->for($ana, 'student')->rating($html, AptitudeLevel::WithHelp)->create(['comment' => 'Montou os títulos certos.']);
        $student = $this->trail($ana, $classroom, $ana);
        $seen = $assessment->version();

        $teacher = $this->trail($classroom->teacher, $classroom, $ana)->call('assess', $assessment->id);
        foreach ($changes as $field => $value) {
            $teacher->set(str_replace('HTML', (string) $html->id, $field), $value);
        }
        $teacher->call('saveAssessment')->assertHasNoErrors();

        $this->actingAs($ana);
        $student->call('acknowledge', $assessment->id, $seen)
            ->assertHasErrors("assessment.{$assessment->id}")->assertNotDispatched('toast')
            ->assertSee('O professor mudou este texto depois que você abriu a página. Leia de novo e confirme.');
        $this->assertNull($assessment->refresh()->acknowledged_at);

        $student->call('acknowledge', $assessment->id, $assessment->version())->assertHasNoErrors();
        $this->assertNotNull($assessment->refresh()->acknowledged_at);
    }

    public function test_student_never_confirms_a_final_report_that_was_reopened_or_delivered_again(): void
    {
        $classroom = Classroom::factory()->create();
        $ana = $this->enroll($classroom, 'Ana Lima');
        Assessment::factory()->for($classroom)->for($ana, 'student')->rating($this->aptitudes($classroom)[0], AptitudeLevel::WithHelp)->create();
        $seen = FinalReview::factory()->for($classroom)->for($ana, 'student')->create(['opinion' => 'Ana monta uma página sem ajuda.'])->version();
        $student = $this->trail($ana, $classroom, $ana)->assertSeeHtml("acknowledgeReview('{$seen}')");

        $this->trail($classroom->teacher, $classroom, $ana)->call('reopen');
        $this->actingAs($ana);
        $student->call('acknowledgeReview', $seen)->assertHasErrors('review')->assertNotDispatched('toast')
            ->assertSee('O professor reabriu a sua trilha. O relatório final volta quando ele terminar.');

        $this->trail($classroom->teacher, $classroom, $ana)->call('writeReview')
            ->set('opinion', 'Ana monta uma página sem ajuda.')->call('saveReview')->assertHasNoErrors();
        $this->actingAs($ana);
        $student->call('acknowledgeReview', $seen)->assertHasErrors('review')
            ->assertSee('O professor mudou este texto depois que você abriu a página. Leia de novo e confirme.');

        $this->assertNull(FinalReview::sole()->acknowledged_at);
    }

    #[TestWith(['assess'], 'avaliação')]
    #[TestWith(['writeReview'], 'parecer')]
    public function test_nothing_that_would_throw_the_open_form_away_stays_on_the_screen(string $form): void
    {
        $classroom = Classroom::factory()->create();
        $ana = $this->enroll($classroom, 'Ana Lima');
        $assessment = Assessment::factory()->for($classroom)->for($ana, 'student')->rating($this->aptitudes($classroom)[0], AptitudeLevel::WithHelp)->create();
        $others = ['wire:click="assess"', "wire:click=\"assess({$assessment->id})\"", "removeAssessment({$assessment->id})", 'wire:click="writeReview"'];

        $trail = $this->trail($classroom->teacher, $classroom, $ana);
        foreach ($others as $button) {
            $trail->assertSeeHtml($button);
        }

        $trail->call($form)->assertDontSeeHtml($others);
    }

    public function test_assessment_the_delivered_report_held_back_waits_in_the_form_for_the_trail_to_reopen(): void
    {
        $classroom = Classroom::factory()->create();
        $ana = $this->enroll($classroom, 'Ana Lima');
        [$html] = $this->aptitudes($classroom);
        Assessment::factory()->for($classroom)->for($ana, 'student')->rating($html, AptitudeLevel::WithHelp)->create();
        $tab = $this->trail($classroom->teacher, $classroom, $ana)->call('assess')
            ->set('title', 'Projeto final')->set("levels.{$html->id}", '3')->set('comment', 'Cuidou do menu do começo ao fim.');

        $this->trail($classroom->teacher, $classroom, $ana)->call('writeReview')->set('opinion', 'Terminou bem.')->call('saveReview')->assertHasNoErrors();

        $tab->call('saveAssessment')->assertHasErrors('levels')
            ->assertSee('Nova avaliação de Ana Lima')
            ->assertSee('O relatório final de Ana Lima já foi entregue. Reabra a trilha para mudar as avaliações.')
            ->call('reopen')->assertHasNoErrors()
            ->assertSet('comment', 'Cuidou do menu do começo ao fim.')
            ->call('saveAssessment')->assertHasNoErrors();

        $this->assertSame('Cuidou do menu do começo ao fim.', $classroom->assessments()->where('title', 'Projeto final')->sole()->comment);
    }

    public function test_assessment_stays_in_the_form_when_the_class_closes_meanwhile(): void
    {
        $classroom = Classroom::factory()->create();
        $ana = $this->enroll($classroom, 'Ana Lima');
        [$html] = $this->aptitudes($classroom);
        $tab = $this->trail($classroom->teacher, $classroom, $ana)->call('assess')->set("levels.{$html->id}", '3');

        $classroom->forceFill(['status' => ClassroomStatus::Archived])->save();

        $tab->call('saveAssessment')->assertHasErrors('levels')
            ->assertSee('Nova avaliação de Ana Lima')->assertSee('Reative a turma para avaliar.');
    }

    public function test_level_that_went_up_and_down_is_not_told_as_unchanged(): void
    {
        $classroom = Classroom::factory()->create();
        $ana = $this->enroll($classroom, 'Ana Lima');
        [$html, $css] = $this->aptitudes($classroom);
        foreach ([AptitudeLevel::WithHelp, AptitudeLevel::OnTheirOwn, AptitudeLevel::WithHelp] as $level) {
            Assessment::factory()->for($classroom)->for($ana, 'student')->rating($html, $level)->rating($css, AptitudeLevel::WithHelp)->create();
        }

        $this->trail($ana, $classroom, $ana)
            ->assertSeeInOrder(['Estrutura em HTML', 'Mudou no caminho e hoje está em 2, como no início.', 'Estilo com CSS', 'Segue em 2 desde o início.']);
    }

    /**
     * @return array<string, array{string, list<mixed>}>
     */
    public static function teacherActions(): array
    {
        return [
            'abrir a avaliação' => ['assess', []],
            'salvar a avaliação' => ['saveAssessment', []],
            'apagar a avaliação' => ['removeAssessment', [1]],
            'abrir o parecer' => ['writeReview', []],
            'salvar o parecer' => ['saveReview', []],
            'reabrir a trilha' => ['reopen', []],
        ];
    }

    /**
     * @param  list<mixed>  $arguments
     */
    #[DataProvider('teacherActions')]
    public function test_student_and_administrator_only_read_the_trail(string $action, array $arguments): void
    {
        $classroom = Classroom::factory()->create();
        $ana = $this->enroll($classroom, 'Ana Lima');
        Assessment::factory()->for($classroom)->for($ana, 'student')->rating($this->aptitudes($classroom)[0], AptitudeLevel::WithHelp)->create();

        $this->trail($ana, $classroom, $ana)->assertOk()->call($action, ...$arguments)->assertForbidden();
        $this->trail(User::factory()->admin()->create(), $classroom, $ana)->assertOk()
            ->assertDontSee(['Corrigir', 'Apagar', 'Escrever relatório final'])
            ->call($action, ...$arguments)->assertForbidden();

        $this->assertDatabaseCount('assessments', 1);
    }

    public function test_classmate_gets_403_and_who_is_outside_the_class_gets_404(): void
    {
        $classroom = Classroom::factory()->create();
        $ana = $this->enroll($classroom, 'Ana Lima');

        $this->trail($this->enroll($classroom, 'Bia Souza'), $classroom, $ana)->assertForbidden();
        $this->trail(User::factory()->create(), $classroom, $ana)->assertNotFound();
        $this->trail(User::factory()->teacher()->create(), $classroom, $ana)->assertNotFound();
        $this->trail(Enrollment::factory()->for($classroom)->pending()->create()->user, $classroom, $ana)->assertNotFound();
    }

    public function test_teacher_never_opens_the_assessment_of_another_student_inside_this_trail(): void
    {
        $classroom = Classroom::factory()->create();
        $ana = $this->enroll($classroom, 'Ana Lima');
        $classmates = Assessment::factory()->for($classroom)->for($this->enroll($classroom, 'Bia Souza'), 'student')->create();
        $foreign = Assessment::factory()->create();

        foreach ([$classmates, $foreign] as $assessment) {
            $this->trail($classroom->teacher, $classroom, $ana)->call('assess', $assessment->id)->assertNotFound();
            $this->trail($classroom->teacher, $classroom, $ana)->call('removeAssessment', $assessment->id)->assertNotFound();
        }

        $this->assertDatabaseCount('assessments', 2);
    }

    public function test_trail_of_a_removed_student_waits_for_their_return(): void
    {
        $classroom = Classroom::factory()->create();
        $enrollment = Enrollment::factory()->for($classroom)->removed()->create();
        Assessment::factory()->for($classroom)->for($enrollment->user, 'student')->rating($this->aptitudes($classroom)[0], AptitudeLevel::WithHelp)->create(['title' => 'Antes de sair']);

        $this->trail($classroom->teacher, $classroom, $enrollment->user)->assertNotFound();
        $this->trail($enrollment->user, $classroom, $enrollment->user)->assertNotFound();

        $enrollment->update(['status' => EnrollmentStatus::Active]);

        $this->trail($classroom->teacher, $classroom, $enrollment->user)->assertOk()->assertSee('Antes de sair');
    }

    public function test_what_the_teacher_writes_is_shown_as_text(): void
    {
        $classroom = Classroom::factory()->create();
        $ana = $this->enroll($classroom, 'Ana Lima');
        $html = Aptitude::factory()->for($classroom)->create(['name' => 'Usa a tag <b>']);
        Assessment::factory()->for($classroom)->for($ana, 'student')->rating($html, AptitudeLevel::WithHelp)
            ->create(['title' => '<script>alert(1)</script>', 'comment' => '<script>alert(2)</script>', 'next_step' => '<script>alert(3)</script>']);
        FinalReview::factory()->for($classroom)->for($ana, 'student')->create(['opinion' => '<script>alert(4)</script>', 'next_step' => '<script>alert(5)</script>']);

        $this->trail($ana, $classroom, $ana)
            ->assertSee(['Usa a tag <b>', '<script>alert(1)</script>', '<script>alert(2)</script>', '<script>alert(3)</script>', '<script>alert(4)</script>', '<script>alert(5)</script>'])
            ->assertDontSeeHtml(['Usa a tag <b>', '<script>alert(']);
    }

    private function assertGoesOnFrom(string $id, Testable $trail): void
    {
        $trail->assertHasNoErrors()->assertDispatched('focus-on', id: $id)->assertSeeHtml("id=\"{$id}\"");
    }

    private function enroll(Classroom $classroom, string $name): User
    {
        return Enrollment::factory()->for($classroom)->for(User::factory()->create(['name' => $name]))->create()->user;
    }

    /**
     * @return Collection<int, Aptitude>
     */
    private function aptitudes(Classroom $classroom): Collection
    {
        return Aptitude::factory()->for($classroom)->count(3)->sequence(
            ['name' => 'Estrutura em HTML', 'position' => 0],
            ['name' => 'Estilo com CSS', 'position' => 1],
            ['name' => 'Trabalho em grupo', 'position' => 2],
        )->create();
    }

    private function trail(User $user, Classroom $classroom, User $student): Testable
    {
        return Livewire::actingAs($user)->test(StudentTrail::class, ['classroom' => $classroom, 'studentId' => $student->id]);
    }
}
