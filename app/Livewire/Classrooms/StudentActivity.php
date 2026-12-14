<?php

namespace App\Livewire\Classrooms;

use App\Models\Classroom;
use App\Models\User;
use App\Support\ClassroomProgress;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;

/**
 * What one student did in the classroom, for whoever manages it.
 */
class StudentActivity extends Component
{
    use WithoutUrlPagination, WithPagination;

    #[Locked]
    public Classroom $classroom;

    #[Locked]
    public int $studentId;

    public function mount(Classroom $classroom, int $studentId): void
    {
        Gate::authorize('oversee', $classroom);

        $this->classroom = $classroom;
        $this->studentId = $studentId;

        $this->student();
    }

    public function render(): View
    {
        Gate::authorize('oversee', $this->classroom);

        $student = $this->student();

        return view('livewire.classrooms.progress.student-activity', [
            'student' => $student,
            'visitedAt' => ClassroomProgress::lastVisits($this->classroom, [$student->id])[$student->id] ?? null,
            'checklist' => ClassroomProgress::checklist($this->classroom, $student->id),
            'muralSeen' => ClassroomProgress::muralViews($this->classroom, [$student->id])[$student->id] ?? 0,
            'muralTotal' => $this->classroom->posts()->count(),
            'balance' => ClassroomProgress::pointsBalance($this->classroom, $student->id),
            'games' => ClassroomProgress::liveGames($this->classroom, $student->id),
            'logs' => ClassroomProgress::timeline($this->classroom, $student->id)->paginate(10, pageName: 'historico'),
        ]);
    }

    /**
     * The student must still be enrolled in this classroom, otherwise the detail does not exist.
     */
    private function student(): User
    {
        return ClassroomProgress::students($this->classroom)->findOrFail($this->studentId, ['id', 'name', 'last_seen_at']);
    }
}
