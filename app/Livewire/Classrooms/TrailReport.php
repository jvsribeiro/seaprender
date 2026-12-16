<?php

namespace App\Livewire\Classrooms;

use App\Models\Classroom;
use App\Support\AptitudeTrail;
use App\Support\ClassroomProgress;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The trail of a student as a document: partial while the class runs, final once the teacher delivers the opinion.
 * The browser prints it or saves it as a PDF.
 */
class TrailReport extends Component
{
    #[Locked]
    public Classroom $classroom;

    #[Locked]
    public int $studentId;

    public function mount(Classroom $classroom, int $student): void
    {
        $this->classroom = $classroom;
        $this->studentId = $student;
    }

    public function render(): View
    {
        Gate::authorize('viewTrail', [$this->classroom, $this->studentId]);

        $student = ClassroomProgress::students($this->classroom)->findOrFail($this->studentId);

        return view('livewire.classrooms.trail-report', [
            ...AptitudeTrail::forStudent($this->classroom, $student->id),
            'student' => $student,
        ])->title('Relatório de '.$student->name);
    }
}
