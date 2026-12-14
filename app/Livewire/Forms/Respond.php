<?php

namespace App\Livewire\Forms;

use App\Actions\Forms\SubmitFormResponse;
use App\Enums\FormQuestionType;
use App\Enums\PointRule;
use App\Models\Form;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Formulário')]
class Respond extends Component
{
    #[Locked]
    public Form $form;

    /** @var array<int, mixed> Answer of each question, keyed by question position. */
    public array $answers = [];

    /** @var array<int, mixed> What the browser counted in each text field. Only used to flag possible pasting. */
    public array $typing = [];

    public function mount(Form $form): void
    {
        Gate::authorize('view', $form->classroom);

        abort_unless(! $form->isDraft() || Gate::allows('manage', $form->classroom), 404);

        $this->form = $form;

        foreach ($form->questions as $index => $question) {
            $type = FormQuestionType::from($question['type']);

            $this->answers[$index] = match ($type) {
                FormQuestionType::Multiple => [],
                FormQuestionType::Choice => null,
                default => '',
            };

            if ($type->isText()) {
                $this->typing[$index] = ['typed' => 0, 'blocked' => 0];
            }
        }
    }

    public function submit(SubmitFormResponse $submitFormResponse): void
    {
        Gate::authorize('view', $this->form->classroom);

        abort_unless(! $this->form->isDraft() && $this->user()->isStudent(), 403);

        $response = $submitFormResponse->handle($this->user(), $this->form, $this->answers, $this->typing);

        $points = $response->wasRecentlyCreated ? $this->form->classroom->pointsFor(PointRule::FormSubmitted) : 0;

        $this->dispatch('toast', message: match (true) {
            $points === 1 => 'Respostas enviadas. Você ganhou 1 ponto.',
            $points > 1 => "Respostas enviadas. Você ganhou {$points} pontos.",
            default => 'Respostas enviadas.',
        });
    }

    public function render(): View
    {
        $classroom = $this->form->classroom;

        Gate::authorize('view', $classroom);

        $user = $this->user();
        $canManage = Gate::allows('manage', $classroom);
        $response = $canManage ? null : $this->form->responses()->where('user_id', $user->id)->first();

        return view('livewire.forms.respond', [
            'classroom' => $classroom,
            'canManage' => $canManage,
            'response' => $response,
            'canAnswer' => ! $canManage && $response === null && $user->isStudent() && $this->form->isPublished() && $classroom->isActive(),
            'questions' => collect($this->form->questions)->map(fn (array $question): array => [
                ...$question,
                'type' => FormQuestionType::from($question['type']),
            ]),
        ])->title($this->form->title);
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
