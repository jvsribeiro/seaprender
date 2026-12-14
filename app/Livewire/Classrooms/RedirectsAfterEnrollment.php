<?php

namespace App\Livewire\Classrooms;

use App\Models\Enrollment;

trait RedirectsAfterEnrollment
{
    private function redirectAfterEnrollment(Enrollment $enrollment): void
    {
        if ($enrollment->isActive()) {
            session()->flash('toast', 'Você entrou na turma. Bons estudos!');
            $this->redirectRoute('classrooms.show', $enrollment->classroom_id, navigate: true);

            return;
        }

        $this->redirectRoute('classrooms.browse', navigate: true);
    }
}
