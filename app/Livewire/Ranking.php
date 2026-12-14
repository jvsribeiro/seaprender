<?php

namespace App\Livewire;

use App\Actions\Classrooms\SetClassroomRanking;
use App\Enums\ClassroomStatus;
use App\Models\Classroom;
use App\Models\User;
use App\Support\ClassroomRanking;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * "Dev Ranking": who earned the most SenaCoins in each running class.
 * It starts off, and each teacher decides if the class sees it.
 */
#[Title('Dev Ranking')]
class Ranking extends Component
{
    #[Url(as: 'turma')]
    public ?int $classroomId = null;

    public function toggleRanking(SetClassroomRanking $setClassroomRanking): void
    {
        $classroom = $this->selected($this->classrooms());
        abort_if($classroom === null, 404);

        $setClassroomRanking->handle($this->user(), $classroom, ! $classroom->ranking_enabled);

        $this->dispatch('toast', message: $classroom->ranking_enabled
            ? 'Dev Ranking ligado. A turma já vê a classificação.'
            : 'Dev Ranking desligado. Só você vê a classificação.');
    }

    public function render(): View
    {
        $user = $this->user();
        $classrooms = $this->classrooms();
        $classroom = $this->selected($classrooms);
        $canManage = $classroom !== null && $user->can('manage', $classroom);
        // The teacher and the administrator see everyone by name; the students see the top of the list.
        $canSeeEveryone = $classroom !== null && $user->can('oversee', $classroom);
        $ranking = $classroom !== null ? ClassroomRanking::for($classroom) : collect();
        $rows = $canSeeEveryone ? $ranking : $ranking->take(ClassroomRanking::TOP);
        $own = $ranking->first(fn (array $row): bool => $row['user']->is($user));

        return view('livewire.ranking', [
            'classrooms' => $classrooms,
            'classroom' => $classroom,
            'canManage' => $canManage,
            'canSeeEveryone' => $canSeeEveryone,
            'rows' => $rows,
            'ownOutside' => $own !== null && ! $rows->contains(fn (array $row): bool => $row['user']->is($user)) ? $own : null,
        ]);
    }

    /**
     * Running classes in the ranking: the teacher's own ones, or the student's ones with the ranking on.
     *
     * @return Collection<int, Classroom>
     */
    private function classrooms(): Collection
    {
        $user = $this->user();
        $query = $user->isStudent()
            ? $user->enrolledClassrooms()->where('classrooms.ranking_enabled', true)
            : Classroom::visibleTo($user);

        return $query->where('classrooms.status', ClassroomStatus::Active->value)->orderBy('classrooms.name')->get();
    }

    /**
     * @param  Collection<int, Classroom>  $classrooms
     */
    private function selected(Collection $classrooms): ?Classroom
    {
        return $classrooms->firstWhere('id', $this->classroomId) ?? $classrooms->first();
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
