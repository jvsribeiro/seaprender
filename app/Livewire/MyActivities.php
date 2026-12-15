<?php

namespace App\Livewire;

use App\Models\User;
use App\Support\ClassroomProgress;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * "Atividades feitas" in the sidebar of a student: how many activities of their classrooms they answered.
 * A click opens the list of what they did, what is still waiting for them and what closed without an answer.
 */
class MyActivities extends Component
{
    /** The list loads only when the student opens it, so the counter stays light on every page. */
    public bool $listOpened = false;

    public function open(): void
    {
        $this->listOpened = true;
    }

    /**
     * An activity done on this page moves the counter at once.
     */
    #[On('activities-changed')]
    public function refreshProgress(): void {}

    public function render(): View
    {
        /** @var User $student */
        $student = Auth::user();

        return view('livewire.my-activities', [
            'progress' => ClassroomProgress::forStudent($student),
            'lists' => $this->listOpened ? ClassroomProgress::checklistForStudent($student) : null,
        ]);
    }
}
