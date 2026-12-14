<?php

namespace App\Livewire\Classrooms;

use App\Actions\Classrooms\JoinClassroom;
use App\Enums\ClassroomStatus;
use App\Enums\EnrollmentStatus;
use App\Models\Classroom;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Procurar turmas')]
class Browse extends Component
{
    use RedirectsAfterEnrollment, WithPagination;

    #[Url(as: 'busca', except: '')]
    public string $search = '';

    public ?int $joining = null;

    public string $code = '';

    public function mount(): void
    {
        Gate::authorize('enroll', Classroom::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function chooseClassroom(?int $classroomId): void
    {
        $this->joining = $classroomId;
        $this->reset('code');
        $this->resetErrorBag('code');
    }

    /**
     * The catalog lists only public classrooms and only helps the student find one. Asking to enter always takes
     * the teacher's code, and the teacher approves the request.
     */
    public function join(JoinClassroom $joinClassroom): void
    {
        Gate::authorize('enroll', Classroom::class);

        $this->validate(['code' => ['required', 'string', 'max:20']], [], ['code' => 'código']);

        $classroom = Classroom::query()->where('is_public', true)->findOrFail($this->joining);

        $this->redirectAfterEnrollment($joinClassroom->handle($this->user(), $this->code, $classroom));
    }

    public function render(): View
    {
        Gate::authorize('enroll', Classroom::class);

        $user = $this->user();
        $term = "%{$this->search}%";

        return view('livewire.classrooms.browse', [
            'classrooms' => Classroom::query()
                ->with(['teacher:id,name', 'enrollments' => fn ($query) => $query->where('user_id', $user->id)])
                ->where('status', ClassroomStatus::Active)
                ->where('is_public', true)
                ->whereDoesntHave('enrollments', fn ($query) => $query
                    ->where('user_id', $user->id)
                    ->where('status', EnrollmentStatus::Removed))
                ->when($this->search !== '', fn ($query) => $query->where(fn ($query) => $query
                    ->whereLike('name', $term)
                    ->orWhereLike('course', $term)
                    ->orWhereLike('curricular_unit', $term)
                    ->orWhereHas('teacher', fn ($query) => $query->whereLike('name', $term))))
                ->orderBy('name')
                ->orderBy('id')
                ->paginate(12),
        ]);
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
