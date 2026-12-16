<?php

namespace App\Livewire\Forms;

use App\Actions\Forms\CloseForm;
use App\Actions\Forms\PublishForm;
use App\Actions\Forms\RemoveForm;
use App\Enums\FormStatus;
use App\Models\Classroom;
use App\Models\Form;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Locked]
    public Classroom $classroom;

    public function mount(Classroom $classroom): void
    {
        Gate::authorize('view', $classroom);

        $this->classroom = $classroom;
    }

    public function publish(int $formId, PublishForm $publishForm): void
    {
        Gate::authorize('manage', $this->classroom);

        $form = $this->form($formId);

        $publishForm->handle($this->user(), $form);

        $this->dispatch('toast', message: 'Formulário publicado no mural.', link: route('forms.show', $form));
    }

    public function close(int $formId, CloseForm $closeForm): void
    {
        Gate::authorize('manage', $this->classroom);

        $closeForm->handle($this->user(), $this->form($formId));

        $this->dispatch('toast', message: 'Formulário encerrado. As respostas continuam guardadas.');
    }

    public function remove(int $formId, RemoveForm $removeForm): void
    {
        Gate::authorize('manage', $this->classroom);

        $removeForm->handle($this->user(), $this->form($formId));

        $this->dispatch('toast', message: 'Formulário excluído.');
    }

    public function render(): View
    {
        Gate::authorize('view', $this->classroom);

        $user = $this->user();
        $canManage = Gate::allows('manage', $this->classroom);
        $students = $this->classroom->activeEnrollments()->select('user_id');

        return view('livewire.forms.index', [
            'canManage' => $canManage,
            'studentCount' => $canManage ? $this->classroom->activeEnrollments()->count() : 0,
            'forms' => Form::query()->where('classroom_id', $this->classroom->id)
                ->when($canManage, fn ($query) => $query
                    ->withCount(['responses' => fn ($responses) => $responses->whereIn('user_id', $students)]))
                ->when(! $canManage, fn ($query) => $query
                    ->where('status', '!=', FormStatus::Draft)
                    ->withExists(['responses as answered' => fn ($responses) => $responses->where('user_id', $user->id)]))
                ->latest('id')
                ->paginate(12, pageName: 'formularios'),
        ]);
    }

    private function form(int $formId): Form
    {
        return Form::query()->where('classroom_id', $this->classroom->id)->findOrFail($formId);
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
