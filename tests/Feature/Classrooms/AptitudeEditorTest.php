<?php

namespace Tests\Feature\Classrooms;

use App\Enums\AptitudeLevel;
use App\Livewire\Classrooms\AptitudeEditor;
use App\Models\Aptitude;
use App\Models\Assessment;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class AptitudeEditorTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_starts_from_the_suggested_list_and_makes_it_their_own(): void
    {
        $classroom = Classroom::factory()->create();

        $this->editor($classroom)
            ->assertSee('Escolha as aptidões da turma')
            ->assertCount('aptitudes', 6)
            ->set('aptitudes.0', ['id' => null, 'name' => ' Estrutura em HTML ', 'description' => 'Monta a página com títulos e listas.'])
            ->call('moveAptitude', 0, 1)
            ->call('removeAptitude', 5)->call('removeAptitude', 4)->call('removeAptitude', 3)
            ->call('addAptitude')->assertDispatched('focus-on', id: 'aptitudes.3.name')->assertSeeHtml('id="aptitudes.3.name"')
            ->set('aptitudes.3.name', 'Estilo com CSS')
            ->call('save')->assertHasNoErrors()
            ->assertDispatched('toast', message: 'Aptidões da turma salvas.')
            ->assertDispatched('aptitudes-closed');

        $this->assertSame(
            ['Visão crítica', 'Estrutura em HTML', 'Criatividade e iniciativa', 'Estilo com CSS'],
            $classroom->aptitudes()->inUse()->pluck('name')->all(),
        );
        $this->assertDatabaseHas('aptitudes', ['name' => 'Estrutura em HTML', 'description' => 'Monta a página com títulos e listas.']);
        $this->assertDatabaseHas('aptitudes', ['name' => 'Estilo com CSS', 'description' => null]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'trail.aptitudes_saved', 'classroom_id' => $classroom->id, 'actor_id' => $classroom->teacher_id]);
    }

    public function test_aptitude_taken_off_the_list_is_archived_after_an_assessment_and_deleted_before_one(): void
    {
        $classroom = Classroom::factory()->create();
        [$assessed, $unused, $kept] = Aptitude::factory()->for($classroom)->count(3)
            ->sequence(['name' => 'Estrutura em HTML'], ['name' => 'Nunca avaliada'], ['name' => 'Estilo com CSS'])->create();
        Assessment::factory()->for($classroom)->rating($assessed, AptitudeLevel::WithHelp)->create();

        $this->editor($classroom)
            ->assertSee('Já avaliada')->assertDontSee('Voltar a usar')
            ->call('removeAptitude', 0)->call('removeAptitude', 0)
            ->assertSee('Voltar a usar: Estrutura em HTML')->assertSee('Voltar a usar: Nunca avaliada')
            ->call('save')->assertHasNoErrors();

        $this->assertNotNull($assessed->refresh()->archived_at);
        $this->assertModelMissing($unused);
        $this->assertSame([$kept->id], $classroom->aptitudes()->inUse()->pluck('id')->all());
        $this->assertDatabaseCount('aptitude_assessment', 1);
    }

    public function test_archived_aptitude_comes_back_with_its_assessments(): void
    {
        $classroom = Classroom::factory()->create();
        Aptitude::factory()->for($classroom)->create(['name' => 'Estilo com CSS']);
        $archived = Aptitude::factory()->for($classroom)->archived()->create(['name' => 'Estrutura em HTML']);
        Assessment::factory()->for($classroom)->rating($archived, AptitudeLevel::WithHelp)->create();

        $this->editor($classroom)
            ->assertSee('Voltar a usar: Estrutura em HTML')
            ->call('restoreAptitude', $archived->id)->call('restoreAptitude', $archived->id)
            ->assertCount('aptitudes', 2)->assertDontSee('Voltar a usar')
            ->call('save')->assertHasNoErrors();

        $this->assertNull($archived->refresh()->archived_at);
        $this->assertSame(1, $archived->assessments()->count());
        $this->assertDatabaseCount('aptitudes', 2);
    }

    public function test_aptitude_taken_off_by_mistake_and_typed_again_keeps_its_assessments(): void
    {
        $classroom = Classroom::factory()->create();
        [$html, $css] = Aptitude::factory()->for($classroom)->count(2)->sequence(['name' => 'Estrutura em HTML'], ['name' => 'Estilo com CSS'])->create();
        Assessment::factory()->for($classroom)->rating($html, AptitudeLevel::WithHelp)->create();

        $this->editor($classroom)
            ->call('removeAptitude', 0)
            ->call('addAptitude')->set('aptitudes.1.name', ' estrutura em html')
            ->call('save')->assertHasNoErrors();

        $this->assertSame([$css->id, $html->id], $classroom->aptitudes()->inUse()->pluck('id')->all());
        $this->assertSame('estrutura em html', $html->refresh()->name);
        $this->assertSame(1, $html->assessments()->count());
        $this->assertDatabaseCount('aptitudes', 2);
    }

    public function test_list_open_in_two_tabs_keeps_what_the_other_one_saved(): void
    {
        $classroom = Classroom::factory()->create();
        [$first, $second] = [$this->editor($classroom), $this->editor($classroom)];

        $first->call('addAptitude')->set('aptitudes.6.name', 'Estilo com CSS')->call('save')->assertHasNoErrors();
        $second->call('removeAptitude', 5)->set('aptitudes.0.description', 'Explica com as próprias palavras.')->call('save')->assertHasNoErrors();

        $this->assertSame(
            ['Domínio da matéria', 'Visão crítica', 'Criatividade e iniciativa', 'Colaboração e comunicação', 'Autonomia digital', 'Atitude sustentável', 'Estilo com CSS'],
            $classroom->aptitudes()->inUse()->pluck('name')->all(),
        );
        $this->assertDatabaseHas('aptitudes', ['name' => 'Domínio da matéria', 'description' => 'Explica com as próprias palavras.']);
    }

    public function test_two_tabs_together_never_pass_ten_aptitudes(): void
    {
        $classroom = Classroom::factory()->create();
        Aptitude::factory()->for($classroom)->count(9)->create();
        [$first, $second] = [$this->editor($classroom), $this->editor($classroom)];

        $first->call('addAptitude')->set('aptitudes.9.name', 'Estrutura em HTML')->call('save')->assertHasNoErrors();
        $second->call('addAptitude')->set('aptitudes.9.name', 'Estilo com CSS')
            ->call('save')->assertHasErrors('aptitudes')->assertSee('Abra a lista de novo para escolher.');

        $this->assertSame(10, $classroom->aptitudes()->count());
        $this->assertDatabaseMissing('aptitudes', ['name' => 'Estilo com CSS']);
    }

    public function test_space_at_the_end_does_not_make_a_name_different(): void
    {
        $classroom = Classroom::factory()->create();

        $this->editor($classroom)
            ->set('aptitudes', [
                ['id' => null, 'name' => 'Estilo com CSS', 'description' => ''],
                ['id' => null, 'name' => 'Estilo com CSS ', 'description' => ''],
            ])
            ->call('save')->assertHasErrors('aptitudes')->assertSee('Cada aptidão precisa de um nome diferente.');

        $this->assertDatabaseEmpty('aptitudes');
    }

    #[TestWith(['', 'Preencha o campo nome da aptidão.'], 'vazio')]
    #[TestWith(['estilo com css', 'Cada aptidão precisa de um nome diferente.'], 'repetido')]
    public function test_name_is_refused(string $name, string $message): void
    {
        $classroom = Classroom::factory()->create();

        $this->editor($classroom)
            ->set('aptitudes', [
                ['id' => null, 'name' => 'Estilo com CSS', 'description' => ''],
                ['id' => null, 'name' => $name, 'description' => ''],
            ])
            ->call('save')->assertHasErrors('aptitudes.1.name')->assertSee($message);

        $this->assertDatabaseEmpty('aptitudes');
    }

    public function test_class_has_from_one_to_ten_aptitudes(): void
    {
        $classroom = Classroom::factory()->create();
        Aptitude::factory()->for($classroom)->count(10)->create();

        $editor = $this->editor($classroom)
            ->assertSee('A turma pode ter até 10 aptidões.')
            ->call('addAptitude')->assertCount('aptitudes', 10);

        $editor->set('aptitudes', array_map(fn (int $number): array => ['id' => null, 'name' => "Aptidão {$number}", 'description' => ''], range(1, 11)))
            ->call('save')->assertHasErrors('aptitudes');
        $editor->set('aptitudes', [])
            ->call('save')->assertHasErrors('aptitudes')->assertSee('Adicione pelo menos uma aptidão.');

        $this->assertSame(10, $classroom->aptitudes()->inUse()->count());
    }

    public function test_list_never_changes_the_aptitudes_of_another_class(): void
    {
        $classroom = Classroom::factory()->create();
        $foreign = Aptitude::factory()->create(['name' => 'Da outra turma']);

        $this->editor($classroom)
            ->set('aptitudes', [['id' => $foreign->id, 'name' => 'Trocada', 'description' => '']])
            ->call('save')->assertHasNoErrors();

        $this->assertSame('Da outra turma', $foreign->refresh()->name);
        $this->assertSame(['Trocada'], $classroom->aptitudes()->pluck('name')->all());
    }

    public function test_closed_class_keeps_its_list(): void
    {
        $classroom = Classroom::factory()->archived()->create();
        Aptitude::factory()->for($classroom)->create(['name' => 'Estilo com CSS']);

        $this->editor($classroom)
            ->set('aptitudes.0.name', 'Outro nome')
            ->call('save')->assertHasErrors('aptitudes')->assertSee('Reative a turma para mudar as aptidões.');

        $this->assertSame(['Estilo com CSS'], $classroom->aptitudes()->pluck('name')->all());
    }

    public function test_only_the_teacher_of_the_class_edits_the_list(): void
    {
        $classroom = Classroom::factory()->create();
        $student = Enrollment::factory()->for($classroom)->create()->user;

        Livewire::actingAs($student)->test(AptitudeEditor::class, ['classroom' => $classroom])->assertForbidden();
        Livewire::actingAs(User::factory()->admin()->create())->test(AptitudeEditor::class, ['classroom' => $classroom])->assertForbidden();
        Livewire::actingAs(User::factory()->teacher()->create())->test(AptitudeEditor::class, ['classroom' => $classroom])->assertNotFound();
    }

    private function editor(Classroom $classroom): Testable
    {
        return Livewire::actingAs($classroom->teacher)->test(AptitudeEditor::class, ['classroom' => $classroom]);
    }
}
