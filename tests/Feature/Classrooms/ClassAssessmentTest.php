<?php

namespace Tests\Feature\Classrooms;

use App\Enums\AptitudeLevel;
use App\Enums\ClassroomStatus;
use App\Enums\EnrollmentStatus;
use App\Livewire\Classrooms\ClassAssessment;
use App\Models\Aptitude;
use App\Models\Assessment;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\FinalReview;
use App\Models\User;
use App\Notifications\ClassroomNotice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class ClassAssessmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_assesses_only_the_students_they_marked(): void
    {
        Notification::fake();
        [$classroom, $html, $css] = $this->classroom();
        $ana = $this->enroll($classroom, 'Ana Lima');
        $bia = $this->enroll($classroom, 'Bia Souza');
        $caio = $this->enroll($classroom, 'Caio Reis');

        $this->page($classroom)
            ->set('title', 'Projeto do cardápio')->set('assessedOn', '2026-03-09')
            ->set('chosen', [(string) $html->id, (string) $css->id])
            ->set("levels.{$ana->id}.{$html->id}", '3')->set("levels.{$ana->id}.{$css->id}", '2')->set("comments.{$ana->id}", 'Ajudou o grupo.')
            ->set("levels.{$bia->id}.{$html->id}", '1')
            ->call('save')->assertHasNoErrors()
            ->assertRedirect(route('classrooms.show', [$classroom, 'aba' => 'trilha']))
            // The back button of the browser would save the same table again.
            ->assertSet('title', '')->assertSet('chosen', [])->assertSet('levels', [])->assertSet('comments', []);

        $this->assertSame('2 alunos avaliados.', session('toast'));
        $this->assertSame([$ana->id, $bia->id], $classroom->assessments()->orderBy('user_id')->pluck('user_id')->all());

        $assessment = $classroom->assessments()->where('user_id', $ana->id)->sole();
        $this->assertSame(['Projeto do cardápio', '2026-03-09', 'Ajudou o grupo.'], [$assessment->title, $assessment->assessed_on->toDateString(), $assessment->comment]);
        $this->assertEquals([$html->id => AptitudeLevel::OnTheirOwn, $css->id => AptitudeLevel::WithHelp], $assessment->levels());
        Notification::assertSentTo([$ana, $bia], ClassroomNotice::class);
        Notification::assertNotSentTo($caio, ClassroomNotice::class);
    }

    public function test_marking_a_whole_column_fills_only_the_students_still_blank(): void
    {
        [$classroom, $html] = $this->classroom();
        $ana = $this->enroll($classroom, 'Ana Lima');
        $bia = $this->enroll($classroom, 'Bia Souza');
        $delivered = $this->enroll($classroom, 'Davi Nunes');
        FinalReview::factory()->for($classroom)->for($delivered, 'student')->create();

        $this->page($classroom)->set('chosen', [(string) $html->id])
            ->assertSeeHtml('1 aluno já recebeu o relatório final e não aparece')->assertDontSeeHtml('Davi Nunes')
            ->set("levels.{$ana->id}.{$html->id}", '1')
            ->call('fillColumn', $html->id, 3)->assertSetStrict('levels', [$ana->id => [$html->id => '1'], $bia->id => [$html->id => '3']])
            ->call('fillColumn', $html->id, 9)->assertSetStrict('levels', [$ana->id => [$html->id => '1'], $bia->id => [$html->id => '3']]);
    }

    public function test_level_of_a_column_the_teacher_closed_is_left_out(): void
    {
        [$classroom, $html, $css] = $this->classroom();
        $ana = $this->enroll($classroom, 'Ana Lima');

        $this->page($classroom)->set('title', 'Projeto do cardápio')
            ->set('chosen', [(string) $html->id, (string) $css->id])
            ->set("levels.{$ana->id}.{$html->id}", '3')->set("levels.{$ana->id}.{$css->id}", '1')
            ->set('chosen', [(string) $html->id])
            ->call('save')->assertHasNoErrors();

        $this->assertSame([$html->id => AptitudeLevel::OnTheirOwn], Assessment::sole()->levels());
    }

    public function test_comment_without_a_level_is_pointed_out_and_nobody_is_assessed(): void
    {
        [$classroom, $html] = $this->classroom();
        $ana = $this->enroll($classroom, 'Ana Lima');
        $bia = $this->enroll($classroom, 'Bia Souza');

        $this->page($classroom)->set('title', 'Projeto do cardápio')->set('chosen', [(string) $html->id])
            ->set("levels.{$ana->id}.{$html->id}", '3')->set("comments.{$bia->id}", 'Faltou no dia.')
            ->call('save')->assertHasErrors("comments.{$bia->id}")
            ->assertSee('Marque um nível para este aluno. Só o comentário não é salvo.');

        $this->assertDatabaseEmpty('assessments');
    }

    public function test_table_without_any_level_is_refused(): void
    {
        [$classroom, $html] = $this->classroom();
        $this->enroll($classroom, 'Ana Lima');

        $this->page($classroom)
            ->call('save')->assertHasErrors(['title', 'chosen'])->assertSee('Escolha pelo menos uma aptidão.')
            ->set('title', 'Projeto do cardápio')->set('chosen', [(string) $html->id])
            ->call('save')->assertHasErrors('levels')->assertSee('Marque o nível de pelo menos um aluno.');

        $this->assertDatabaseEmpty('assessments');
    }

    public function test_level_for_a_student_of_another_class_is_ignored(): void
    {
        [$classroom, $html] = $this->classroom();
        $ana = $this->enroll($classroom, 'Ana Lima');
        $outsider = Enrollment::factory()->create()->user;

        $this->page($classroom)->set('title', 'Projeto do cardápio')->set('chosen', [(string) $html->id])
            ->set("levels.{$ana->id}.{$html->id}", '3')->set("levels.{$outsider->id}.{$html->id}", '3')
            ->call('save')->assertHasNoErrors();

        $this->assertSame([$ana->id], Assessment::query()->pluck('user_id')->all());
    }

    public function test_student_who_left_the_table_meanwhile_is_named_before_anybody_is_assessed(): void
    {
        [$classroom, $html] = $this->classroom();
        $delivered = $this->enroll($classroom, 'Ana Lima');
        $removed = $this->enroll($classroom, 'Bia Souza');
        $caio = $this->enroll($classroom, 'Caio Reis');
        $outsider = User::factory()->create(['name' => 'Davi Nunes']);

        $page = $this->page($classroom)->set('title', 'Projeto do cardápio')->set('chosen', [(string) $html->id]);
        foreach ([$delivered, $removed, $caio, $outsider] as $student) {
            $page->set("levels.{$student->id}.{$html->id}", '3');
        }

        FinalReview::factory()->for($classroom)->for($delivered, 'student')->create();
        $classroom->enrollments()->where('user_id', $removed->id)->sole()->update(['status' => EnrollmentStatus::Removed]);

        $page->call('save')->assertHasErrors('levels')
            ->assertSee('Fora desta avaliação, porque o relatório final já foi entregue ou a matrícula acabou: Ana Lima e Bia Souza.')
            ->assertDontSee('Davi Nunes');
        $this->assertDatabaseEmpty('assessments');

        $page->call('save')->assertHasNoErrors();
        $this->assertSame([$caio->id], $classroom->assessments()->pluck('user_id')->all());
    }

    public function test_aptitude_archived_meanwhile_is_pointed_out_before_anybody_is_assessed(): void
    {
        [$classroom, $html, $css] = $this->classroom();
        $ana = $this->enroll($classroom, 'Ana Lima');
        $page = $this->page($classroom)->set('title', 'Projeto do cardápio')->set('chosen', [(string) $html->id, (string) $css->id])
            ->set("levels.{$ana->id}.{$html->id}", '3')->set("levels.{$ana->id}.{$css->id}", '2');

        $html->update(['archived_at' => now()]);

        $page->call('save')->assertHasErrors('chosen')
            ->assertSee('Uma das aptidões marcadas saiu da lista da turma. Confira a tabela e salve de novo.');
        $this->assertDatabaseEmpty('assessments');

        $page->call('save')->assertHasNoErrors();
        $this->assertSame([$css->id => AptitudeLevel::WithHelp], Assessment::sole()->levels());
    }

    public function test_table_stays_on_the_screen_when_the_class_closes_meanwhile(): void
    {
        [$classroom, $html] = $this->classroom();
        $ana = $this->enroll($classroom, 'Ana Lima');
        $page = $this->page($classroom)->set('title', 'Projeto do cardápio')->set('chosen', [(string) $html->id])->set("levels.{$ana->id}.{$html->id}", '3');

        $classroom->forceFill(['status' => ClassroomStatus::Archived])->save();

        $page->call('save')->assertHasErrors('levels')->assertSee('Reative a turma para avaliar.')->assertSee('Nível de cada aluno');
        $this->assertDatabaseEmpty('assessments');
    }

    public function test_closed_class_takes_no_assessment(): void
    {
        [$classroom, $html] = $this->classroom();
        $ana = $this->enroll($classroom, 'Ana Lima');
        $classroom->forceFill(['status' => ClassroomStatus::Archived])->save();

        $this->page($classroom)->assertSee('Turma encerrada: reabra para fazer novas avaliações.')
            ->set('title', 'Projeto do cardápio')->set('chosen', [(string) $html->id])->set("levels.{$ana->id}.{$html->id}", '3')
            ->call('save')->assertHasErrors('levels');

        $this->assertDatabaseEmpty('assessments');
    }

    public function test_only_the_teacher_of_the_class_opens_the_page(): void
    {
        [$classroom] = $this->classroom();
        $page = route('classrooms.trail.assess', $classroom);

        $this->get($page)->assertRedirect(route('login'));
        $this->actingAs($this->enroll($classroom, 'Ana Lima'))->get($page)->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get($page)->assertForbidden();
        $this->actingAs(User::factory()->teacher()->create())->get($page)->assertNotFound();
        $this->actingAs($classroom->teacher)->get($page)->assertOk()->assertSeeInOrder(['Avaliar a turma', 'Estrutura em HTML', 'Estilo com CSS']);
    }

    /**
     * @return array{Classroom, Aptitude, Aptitude}
     */
    private function classroom(): array
    {
        $classroom = Classroom::factory()->create();

        return [$classroom, ...Aptitude::factory()->for($classroom)->count(2)->sequence(
            ['name' => 'Estrutura em HTML', 'position' => 0],
            ['name' => 'Estilo com CSS', 'position' => 1],
        )->create()];
    }

    private function enroll(Classroom $classroom, string $name): User
    {
        return Enrollment::factory()->for($classroom)->for(User::factory()->create(['name' => $name]))->create()->user;
    }

    private function page(Classroom $classroom): Testable
    {
        return Livewire::actingAs($classroom->teacher)->test(ClassAssessment::class, ['classroom' => $classroom]);
    }
}
