<?php

namespace App\Livewire\Classrooms;

use App\Actions\Classrooms\JoinClassroom;
use App\Enums\ClassroomStatus;
use App\Models\Classroom;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Convite de turma')]
class Invite extends Component
{
    use RedirectsAfterEnrollment;

    #[Locked]
    public string $code = '';

    #[Locked]
    public ?int $classroomId = null;

    public function mount(string $code, JoinClassroom $joinClassroom): void
    {
        $this->code = Str::upper(trim($code));
        $this->classroomId = $joinClassroom->lookup($this->user(), $this->code)?->id;
    }

    public function join(JoinClassroom $joinClassroom): void
    {
        $this->redirectAfterEnrollment($joinClassroom->handle($this->user(), $this->code));
    }

    public function render(): View
    {
        return view('livewire.classrooms.invite', [
            'classroom' => $this->classroomId === null ? null : Classroom::with(['teacher:id,name', 'enrollments' => fn ($query) => $query->where('user_id', Auth::id())])
                ->where('enrollment_code', $this->code)
                ->where('status', ClassroomStatus::Active)
                ->find($this->classroomId),
        ]);
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }
}
