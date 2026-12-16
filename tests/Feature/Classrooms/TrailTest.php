<?php

namespace Tests\Feature\Classrooms;

use App\Enums\AptitudeLevel;
use App\Enums\UserRole;
use App\Livewire\Classrooms\AptitudeEditor;
use App\Livewire\Classrooms\Show;
use App\Livewire\Classrooms\StudentActivity;
use App\Livewire\Classrooms\StudentTrail;
use App\Livewire\Classrooms\Trail;
use App\Models\Aptitude;
use App\Models\Assessment;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\FinalReview;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class TrailTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_sees_the_latest_level_of_each_student_and_who_is_due_for_an_assessment(): void
    {
        $this->travelTo('2026-04-20 09:00:00');
        [$classroom, $html, $css] = $this->classroom();
        $ana = $this->enroll($classroom, 'Ana Lima');
        $bia = $this->enroll($classroom, 'Bia Souza');
        $this->enroll($classroom, 'Caio Reis');
        $davi = $this->enroll($classroom, 'Davi Nunes');
        // The one typed first is about the latest day.
        $this->assess($classroom, $ana, '2026-04-18', [[$html, AptitudeLevel::OnTheirOwn]]);
        $this->assess($classroom, $ana, '2026-04-02', [[$html, AptitudeLevel::NotYet], [$css, AptitudeLevel::WithHelp]]);
        $this->assess($classroom, $bia, '2026-03-20', [[$html, AptitudeLevel::WithHelp]]);
        $this->assess($classroom, $davi, '2026-02-10', [[$html, AptitudeLevel::OnTheirOwn]]);
        FinalReview::factory()->for($classroom)->for($davi, 'student')->create();

        Livewire::actingAs($classroom->teacher)->test(Trail::class, ['classroom' => $classroom])
            ->assertViewHas('summary', ['students' => 4, 'assessed' => 3, 'due' => 2, 'delivered' => 1])
            ->assertViewHas('rows', fn (LengthAwarePaginator $rows): bool => $rows->pluck('levels', 'name')->all() == [
                'Ana Lima' => [$html->id => AptitudeLevel::OnTheirOwn, $css->id => AptitudeLevel::WithHelp],
                'Bia Souza' => [$html->id => AptitudeLevel::WithHelp],
                'Caio Reis' => [],
                'Davi Nunes' => [$html->id => AptitudeLevel::OnTheirOwn],
            ])
            ->assertSeeInOrder(['Ana Lima', '18/04/2026', 'Bia Souza', '20/03/2026', 'Há mais de 30 dias', 'Caio Reis', 'Nenhuma ainda', 'Davi Nunes', 'Relatório entregue'])
            ->assertViewHas('spread', [
                ['name' => 'Estrutura em HTML', 'counts' => [1 => 0, 2 => 1, 3 => 2, 4 => 0], 'seen' => 3, 'unseen' => 1],
                ['name' => 'Estilo com CSS', 'counts' => [1 => 0, 2 => 1, 3 => 0, 4 => 0], 'seen' => 1, 'unseen' => 3],
            ]);
    }

    /**
     * @param  list<string>  $listed
     */
    #[TestWith(['todos', '', ['Álvaro Dias', 'Bia Souza', 'Caio Reis']], 'todos')]
    #[TestWith(['avaliar', '', ['Caio Reis']], 'para avaliar')]
    #[TestWith(['sem-relatorio', '', ['Álvaro Dias', 'Caio Reis']], 'sem relatório final')]
    #[TestWith(['entregue', '', ['Bia Souza']], 'relatório entregue')]
    #[TestWith(['inventado', 'alvaro', ['Álvaro Dias']], 'busca sem acento')]
    public function test_teacher_filters_the_class_map(string $filter, string $search, array $listed): void
    {
        [$classroom, $html] = $this->classroom();
        $this->assess($classroom, $this->enroll($classroom, 'Álvaro Dias'), today()->toDateString(), [[$html, AptitudeLevel::WithHelp]]);
        FinalReview::factory()->for($classroom)->for($this->enroll($classroom, 'Bia Souza'), 'student')->create();
        $this->enroll($classroom, 'Caio Reis');

        Livewire::actingAs($classroom->teacher)->test(Trail::class, ['classroom' => $classroom])
            ->set('filter', $filter)->set('search', $search)
            ->assertViewHas('rows', fn (LengthAwarePaginator $rows): bool => $rows->pluck('name')->sort()->values()->all() === collect($listed)->sort()->values()->all());
    }

    public function test_teacher_opens_a_student_from_the_map_or_from_a_link_and_goes_back(): void
    {
        [$classroom] = $this->classroom();
        $ana = $this->enroll($classroom, 'Ana Lima');

        Livewire::actingAs($classroom->teacher)->test(Trail::class, ['classroom' => $classroom])
            ->assertDontSeeLivewire(StudentTrail::class)
            ->call('showStudent', $ana->id)->assertSet('student', (string) $ana->id)->assertSeeLivewire(StudentTrail::class)
            ->call('closeStudent')->assertSet('student', '')->assertDontSeeLivewire(StudentTrail::class)
            ->call('showStudent', User::factory()->create()->id)->assertNotFound();

        $this->actingAs($classroom->teacher)->get(route('classrooms.show', [$classroom, 'aba' => 'trilha', 'aluno' => $ana->id]))
            ->assertOk()->assertSeeInOrder(['Voltar para o mapa da turma', 'Ana Lima', 'Esta trilha ainda não começou']);
    }

    public function test_page_moves_to_what_the_teacher_opened_and_back_to_where_they_were(): void
    {
        [$classroom] = $this->classroom();
        $ana = $this->enroll($classroom, 'Ana Lima');

        $page = Livewire::actingAs($classroom->teacher)->test(Trail::class, ['classroom' => $classroom]);

        $page->call('showStudent', $ana->id);
        $this->assertMovesTo('trilha-do-aluno', $page);

        $page->call('closeStudent');
        $this->assertMovesTo("aluno-{$ana->id}", $page);

        $page->call('editAptitudes');
        $this->assertMovesTo('editor-de-aptidoes', $page);

        $page->dispatch('aptitudes-closed');
        $this->assertMovesTo('mudar-aptidoes', $page);
    }

    public function test_student_only_reaches_their_own_trail(): void
    {
        [$classroom, $html] = $this->classroom();
        $ana = $this->enroll($classroom, 'Ana Lima');
        $bia = $this->enroll($classroom, 'Bia Souza');
        $this->assess($classroom, $bia, today()->toDateString(), [[$html, AptitudeLevel::NotYet]], 'Comentário reservado da Bia.');

        $this->actingAs($ana)->get(route('classrooms.show', [$classroom, 'aba' => 'trilha', 'aluno' => $bia->id]))
            ->assertOk()
            ->assertSee(['Minha trilha', 'Sua trilha começa na primeira avaliação'])
            ->assertDontSee(['Bia Souza', 'Comentário reservado da Bia.', 'Voltar para o mapa da turma', 'Avaliar a turma']);

        Livewire::actingAs($ana)->test(Trail::class, ['classroom' => $classroom])->call('showStudent', $bia->id)->assertForbidden();
        Livewire::actingAs($ana)->test(Trail::class, ['classroom' => $classroom])->call('editAptitudes')->assertForbidden();
    }

    public function test_administrator_reads_the_map_and_changes_nothing(): void
    {
        [$classroom] = $this->classroom();
        $ana = $this->enroll($classroom, 'Ana Lima');
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)->test(Trail::class, ['classroom' => $classroom])
            ->assertSee(['Mapa da turma', 'o professor avalia e comenta durante o curso'])
            ->assertDontSee(['Avaliar a turma', 'Mudar aptidões'])
            ->call('showStudent', $ana->id)->assertSeeLivewire(StudentTrail::class);
        Livewire::actingAs($admin)->test(Trail::class, ['classroom' => $classroom])->call('editAptitudes')->assertForbidden();
    }

    public function test_trail_does_not_exist_for_who_is_outside_the_class(): void
    {
        [$classroom] = $this->classroom();

        foreach ([
            User::factory()->create(),
            User::factory()->teacher()->create(),
            Enrollment::factory()->for($classroom)->pending()->create()->user,
            Enrollment::factory()->for($classroom)->removed()->create()->user,
        ] as $outsider) {
            Livewire::actingAs($outsider)->test(Trail::class, ['classroom' => $classroom])->assertNotFound();
        }
    }

    public function test_student_who_became_a_teacher_keeps_the_class_without_the_trail_tab(): void
    {
        [$classroom] = $this->classroom();
        $ana = $this->enroll($classroom, 'Ana Lima');
        $ana->forceFill(['role' => UserRole::Teacher])->save();

        Livewire::actingAs($ana)->withQueryParams(['aba' => 'trilha'])->test(Show::class, ['classroom' => $classroom])
            ->assertOk()
            ->assertViewHas('tabs', fn (array $tabs): bool => ! array_key_exists('trilha', $tabs))
            ->assertViewHas('activeTab', 'mural');
    }

    public function test_new_class_asks_the_teacher_for_the_aptitudes_and_tells_the_others_to_wait(): void
    {
        $classroom = Classroom::factory()->create();

        Livewire::actingAs($classroom->teacher)->test(Trail::class, ['classroom' => $classroom])->assertSeeLivewire(AptitudeEditor::class);
        Livewire::actingAs(User::factory()->admin()->create())->test(Trail::class, ['classroom' => $classroom])
            ->assertDontSeeLivewire(AptitudeEditor::class)
            ->assertSee(['A turma ainda não tem aptidões', 'O professor escolhe o que observar']);
        $this->actingAs($this->enroll($classroom, 'Ana Lima'))->get(route('classrooms.show', [$classroom, 'aba' => 'trilha']))
            ->assertOk()->assertSee('Sua trilha começa na primeira avaliação');
    }

    public function test_teacher_is_reminded_of_the_reports_before_closing_the_class(): void
    {
        [$classroom, $html] = $this->classroom();
        $ana = $this->enroll($classroom, 'Ana Lima');
        $bia = $this->enroll($classroom, 'Bia Souza');
        $this->enroll($classroom, 'Caio Reis');
        $this->assess($classroom, $ana, today()->toDateString(), [[$html, AptitudeLevel::WithHelp]]);
        $this->assess($classroom, $bia, today()->toDateString(), [[$html, AptitudeLevel::WithHelp]]);

        $this->actingAs($classroom->teacher)->get(route('classrooms.show', $classroom))
            ->assertOk()->assertSee('2 alunos avaliados ainda estão sem o relatório final da trilha.');

        FinalReview::factory()->for($classroom)->for($ana, 'student')->create();
        FinalReview::factory()->for($classroom)->for($bia, 'student')->create();

        $this->actingAs($classroom->teacher)->get(route('classrooms.show', $classroom))
            ->assertOk()->assertDontSee('sem o relatório final');
    }

    public function test_no_page_of_the_trail_opens_while_the_teacher_keeps_it_off(): void
    {
        [$classroom, $html] = $this->classroom();
        $ana = $this->enroll($classroom, 'Ana Lima');
        $this->assess($classroom, $ana, today()->toDateString(), [[$html, AptitudeLevel::WithHelp]]);
        $classroom->update(['trail_enabled' => false]);

        foreach ([$classroom->teacher, $ana, User::factory()->admin()->create()] as $person) {
            $this->actingAs($person)->get(route('classrooms.trail.report', [$classroom, $ana]))->assertNotFound();
            $this->get(route('classrooms.trail.assess', $classroom))->assertNotFound();
            Livewire::test(Trail::class, ['classroom' => $classroom])->assertNotFound();
        }

        Livewire::actingAs($classroom->teacher)->test(StudentActivity::class, ['classroom' => $classroom, 'studentId' => $ana->id])
            ->assertOk()->assertDontSee('Ver trilha de aptidões');
    }

    public function test_page_left_open_takes_nothing_after_the_trail_is_turned_off(): void
    {
        [$classroom, $html] = $this->classroom();
        $ana = $this->enroll($classroom, 'Ana Lima');
        $this->assess($classroom, $ana, today()->toDateString(), [[$html, AptitudeLevel::WithHelp]]);
        $assessment = Assessment::sole();
        $student = Livewire::actingAs($ana)->test(StudentTrail::class, ['classroom' => $classroom, 'studentId' => $ana->id]);
        $teacher = Livewire::actingAs($classroom->teacher)->test(StudentTrail::class, ['classroom' => $classroom, 'studentId' => $ana->id])
            ->call('assess')->set('title', 'Projeto do cardápio')->set("levels.{$html->id}", '3');

        $classroom->update(['trail_enabled' => false]);

        $teacher->call('saveAssessment')->assertNotFound();
        $this->actingAs($ana);
        $student->call('acknowledge', $assessment->id, $assessment->version())->assertNotFound();
        $this->assertDatabaseCount('assessments', 1);
        $this->assertNull($assessment->refresh()->acknowledged_at);
    }

    private function assertMovesTo(string $id, Testable $page): void
    {
        $page->assertDispatched('focus-on', id: $id, scroll: true)->assertSeeHtml("id=\"{$id}\"");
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

    /**
     * @param  list<array{Aptitude, AptitudeLevel}>  $levels
     */
    private function assess(Classroom $classroom, User $student, string $day, array $levels, ?string $comment = null): void
    {
        collect($levels)
            ->reduce(
                fn ($factory, array $seen) => $factory->rating(...$seen),
                Assessment::factory()->for($classroom)->for($student, 'student'),
            )
            ->create(['assessed_on' => $day, 'comment' => $comment]);
    }
}
