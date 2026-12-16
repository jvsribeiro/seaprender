<?php

namespace Tests\Feature;

use App\Livewire\Tour;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\User;
use App\Support\GuidedTours;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class GuidedTourTest extends TestCase
{
    use RefreshDatabase;

    public function test_tour_opens_on_the_first_visit_and_stays_closed_after_it_is_finished(): void
    {
        $student = User::factory()->create();

        $this->actingAs($student)->get(route('dashboard'))
            ->assertOk()->assertSeeLivewire(Tour::class)->assertSee('Ver o tour');

        Livewire::actingAs($student)->test(Tour::class, ['name' => 'student-welcome'])
            ->assertSet('autostart', true)
            ->call('finish');

        $this->assertTrue($student->refresh()->hasSeenTour('student-welcome'));

        Livewire::actingAs($student)->test(Tour::class, ['name' => 'student-welcome'])->assertSet('autostart', false);
        Livewire::actingAs($student)->test(Tour::class, ['name' => 'student-classroom'])->assertSet('autostart', true);
    }

    #[TestWith(['student-classroom'])]
    #[TestWith(['teacher-classroom'])]
    public function test_every_tab_the_tour_explains_is_on_the_classroom_page(string $tour): void
    {
        $enrollment = Enrollment::factory()->create();
        $user = $tour === 'student-classroom' ? $enrollment->user : $enrollment->classroom->teacher;

        $page = $this->actingAs($user)->get(route('classrooms.show', $enrollment->classroom))->assertOk();

        $tabs = collect(GuidedTours::steps($tour))->pluck('target')->filter(fn (?string $target): bool => str_contains((string) $target, 'tab-'));
        $this->assertContains('[data-tour="tab-trilha"]', $tabs);
        $tabs->each(fn (string $target) => $page->assertSeeHtml(trim($target, '[]')));
    }

    public function test_each_role_gets_its_own_tour_and_unknown_tours_are_ignored(): void
    {
        $enrollment = Enrollment::factory()->create();
        $classroom = $enrollment->classroom;

        $this->actingAs($enrollment->user)->get(route('classrooms.show', $classroom))
            ->assertOk()->assertSee('Esta é a sua turma')->assertDontSee('Mostre este código na aula');

        $this->actingAs($classroom->teacher)->get(route('classrooms.show', $classroom))
            ->assertOk()->assertSee('Mostre este código na aula')->assertDontSee('Esta é a sua turma');

        Livewire::actingAs($enrollment->user)->test(Tour::class, ['name' => 'inventado'])
            ->assertSet('tour', '')->assertSet('autostart', false)
            ->call('finish');

        $this->assertNull($enrollment->user->refresh()->tours_seen);
        $this->actingAs(Classroom::factory()->create()->teacher)->get(route('classrooms.create'))->assertOk()->assertDontSee('Ver o tour');
    }
}
