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
 * How one student is doing in the classroom, for whoever manages it: what they did and where their SenaCoins came from.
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
            'points' => ClassroomProgress::pointSources($this->classroom, $student->id),
            'pointHistory' => ClassroomProgress::pointHistory($this->classroom, $student->id)->paginate(10, pageName: 'senacoins'),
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
