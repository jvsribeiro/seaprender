<?php

namespace App\Livewire\Classrooms;

use App\Enums\ClassroomStatus;
use App\Enums\EnrollmentStatus;
use App\Models\Classroom;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Turmas')]
class Index extends Component
{
    use WithPagination;

    #[Url(as: 'busca', except: '')]
    public string $search = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
        $this->resetPage('encerradas');
    }

    public function render(): View
    {
        /** @var User $user */
        $user = Auth::user();

        return view('livewire.classrooms.index', [
            'requests' => $user->isStudent()
                ? $user->enrollments()
                    ->where('status', EnrollmentStatus::Pending)
                    ->whereRelation('classroom', 'status', ClassroomStatus::Active)
                    ->with('classroom.teacher:id,name')
                    ->latest('id')
                    ->get()
                : collect(),
            'classrooms' => $this->listed($user, ClassroomStatus::Active)->paginate(12),
            'closedClassrooms' => $this->listed($user, ClassroomStatus::Archived)->paginate(12, pageName: 'encerradas'),
        ]);
    }

    /**
     * @return Builder<Classroom>
     */
    private function listed(User $user, ClassroomStatus $status): Builder
    {
        return Classroom::visibleTo($user)
            ->where('status', $status)
            ->with('teacher:id,name')
            ->withCount('activeEnrollments')
            ->when($this->search !== '', fn ($query) => $query->whereLike('name', "%{$this->search}%"))
            ->orderByDesc('id');
    }
}
