<?php

namespace Tests\Feature\Classrooms;

use App\Enums\AptitudeLevel;
use App\Enums\PostType;
use App\Livewire\Classrooms\AptitudeEditor;
use App\Livewire\Classrooms\StudentTrail;
use App\Models\Aptitude;
use App\Models\Assessment;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TrailReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_partial_report_gathers_the_levels_the_comments_and_the_sources(): void
    {
        $this->travelTo('2026-03-20 09:00:00');
        [$classroom, $html, $css] = $this->classroom();
        $ana = $this->enroll($classroom, 'Ana Lima');
        Assessment::factory()->for($classroom)->for($ana, 'student')->rating($html, AptitudeLevel::NotYet)->rating($css, AptitudeLevel::WithHelp)
            ->create(['title' => 'Ponto de partida', 'assessed_on' => '2026-03-02', 'comment' => 'Confunde o caminho das imagens.', 'next_step' => 'Refazer o exercício das pastas.']);
        Assessment::factory()->for($classroom)->for($ana, 'student')->rating($html, AptitudeLevel::OnTheirOwn)
            ->create(['title' => 'Página de receitas', 'assessed_on' => '2026-03-16']);

        $this->actingAs($ana)->get(route('classrooms.trail.report', [$classroom, $ana]))
            ->assertOk()
            ->assertSeeInOrder([
                'Relatório parcial', 'Ana Lima', 'Programação Web', 'Situação em:', '20/03/2026',
                '2 avaliações', 'entre 02/03/2026 e 16/03/2026', 'mostra por conta própria 1 das 3 aptidões', '1 aptidão subiu de nível',
                'Já faz por conta própria', 'Estrutura em HTML', 'Ainda em desenvolvimento', 'Estilo com CSS', 'Sem avaliação', 'Trabalho em grupo',
                'Ponto de partida', 'Estrutura em HTML: 1', 'Confunde o caminho das imagens.', 'Próximo passo:', 'Refazer o exercício das pastas.',
                'A participação não muda o nível das aptidões.', 'Fontes que orientaram a trilha', 'BRASIL. Lei nº 9.394', 'SENAC. Departamento Nacional.', 'BROOKHART',
            ])
            ->assertDontSee('Parecer final');
    }

    public function test_final_report_keeps_what_was_delivered_after_the_class_moves_on(): void
    {
        $this->travelTo('2026-06-30 18:00:00');
        [$classroom, $html] = $this->classroom();
        $archived = Aptitude::factory()->for($classroom)->archived()->create(['name' => 'Aptidão antiga']);
        $ana = $this->enroll($classroom, 'Ana Lima');
        Post::factory()->for($classroom)->create(['type' => PostType::Activity]);
        Assessment::factory()->for($classroom)->for($ana, 'student')->rating($html, AptitudeLevel::OnTheirOwn)->create();

        Livewire::actingAs($classroom->teacher)->test(StudentTrail::class, ['classroom' => $classroom, 'studentId' => $ana->id])
            ->call('writeReview')->set('opinion', 'Ana monta uma página sem ajuda.')->call('saveReview')->assertHasNoErrors();

        // The list now starts with one that was archived, goes on with a new one and loses two of the report: one the
        // student was assessed in and one nobody ever was.
        $this->travel(3)->days();
        $editor = Livewire::actingAs($classroom->teacher)->test(AptitudeEditor::class, ['classroom' => $classroom])->call('restoreAptitude', $archived->id);
        [, , $teamwork, $restored] = $editor->get('aptitudes');
        $editor->set('aptitudes', [$restored, ['id' => null, 'name' => 'Aptidão da turma nova', 'description' => ''], $teamwork])
            ->call('save')->assertHasNoErrors();
        Post::factory()->for($classroom)->count(2)->create(['type' => PostType::Activity]);

        $this->assertSame(['Aptidão antiga', 'Aptidão da turma nova', 'Trabalho em grupo'], $classroom->aptitudes()->inUse()->pluck('name')->all());
        $this->actingAs($ana)->get(route('classrooms.trail.report', [$classroom, $ana]))
            ->assertOk()
            ->assertSeeInOrder([
                'Relatório final', 'Entregue em:', '30/06/2026', '1 das 3 aptidões', 'Parecer final', 'Ana monta uma página sem ajuda.',
                'Mapa de aptidões', 'Estrutura em HTML', 'Estilo com CSS', 'Trabalho em grupo', '0 de 1 atividades da turma feitas',
            ])
            ->assertDontSee(['Aptidão antiga', 'Aptidão da turma nova']);
    }

    public function test_long_course_splits_the_evolution_in_tables_that_fit_the_paper(): void
    {
        [$classroom, $html] = $this->classroom();
        $ana = $this->enroll($classroom, 'Ana Lima');
        Assessment::factory()->for($classroom)->for($ana, 'student')->rating($html, AptitudeLevel::WithHelp)->count(12)->create();

        $this->actingAs($classroom->teacher)->get(route('classrooms.trail.report', [$classroom, $ana]))
            ->assertOk()
            ->assertSeeInOrder(['da avaliação 1 à 10', 'da avaliação 11 à 12']);
    }

    public function test_report_opens_for_the_student_the_teacher_and_the_administrator_only(): void
    {
        [$classroom] = $this->classroom();
        $ana = $this->enroll($classroom, 'Ana Lima');
        $report = route('classrooms.trail.report', [$classroom, $ana]);

        $this->get($report)->assertRedirect(route('login'));

        foreach ([$ana, $classroom->teacher, User::factory()->admin()->create()] as $reader) {
            $this->actingAs($reader)->get($report)->assertOk()->assertSee('Ainda sem avaliação');
        }

        $this->actingAs($this->enroll($classroom, 'Bia Souza'))->get($report)->assertForbidden();
        $this->actingAs(User::factory()->create())->get($report)->assertNotFound();
        $this->actingAs(User::factory()->teacher()->create())->get($report)->assertNotFound();
        $this->actingAs($classroom->teacher)->get(route('classrooms.trail.report', [$classroom, User::factory()->create()]))->assertNotFound();
        $this->get("/turmas/{$classroom->id}/trilha/99999999999999999999/relatorio")->assertNotFound();
    }

    /**
     * @return array{Classroom, Aptitude, Aptitude, Aptitude}
     */
    private function classroom(): array
    {
        $classroom = Classroom::factory()->create();

        return [$classroom, ...Aptitude::factory()->for($classroom)->count(3)->sequence(
            ['name' => 'Estrutura em HTML', 'position' => 0],
            ['name' => 'Estilo com CSS', 'position' => 1],
            ['name' => 'Trabalho em grupo', 'position' => 2],
        )->create()];
    }

    private function enroll(Classroom $classroom, string $name): User
    {
        return Enrollment::factory()->for($classroom)->for(User::factory()->create(['name' => $name]))->create()->user;
    }
}
