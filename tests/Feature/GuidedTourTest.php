<?php

namespace Tests\Feature;

use App\Livewire\Tour;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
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
