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

        session()->flash('toast', $enrollment->wasRecentlyCreated
            ? 'Pedido enviado! Assim que o professor aprovar, a turma aparece aqui.'
            : 'Seu pedido já está com o professor. Assim que ele aprovar, a turma aparece aqui.');
        $this->redirectRoute('classrooms.index', navigate: true);
    }
}
