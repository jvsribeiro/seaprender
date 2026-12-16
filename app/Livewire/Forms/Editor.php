<?php

namespace App\Livewire\Forms;

use App\Actions\Forms\PublishForm;
use App\Actions\Forms\SaveForm;
use App\Enums\FormQuestionType;
use App\Enums\PointRule;
use App\Enums\PointTiming;
use App\Models\Classroom;
use App\Models\Form;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Formulário')]
class Editor extends Component
{
    #[Locked]
    public int $classroomId;

    #[Locked]
    public ?int $formId = null;

    public string $title = '';

    public string $description = '';

    public string $points = '';

    public string $pointsTiming = 'instant';

    /** Lets the students paste text in the text answers. Off by default: only typed text counts. */
    public bool $allowPaste = false;

    /** @var list<array{type: string, prompt: string, required: bool, options: list<string>}> */
    public array $questions = [];

    public function mount(?Classroom $classroom = null, ?Form $form = null): void
    {
        $classroom = $form?->exists ? $form->classroom : $classroom;

        Gate::authorize('manage', $classroom);

        $this->classroomId = $classroom->id;

        if (! $form?->exists) {
            $this->points = (string) $classroom->pointsFor(PointRule::FormSubmitted);
            $this->addQuestion();

            return;
        }

        $this->formId = $form->id;
        $this->title = $form->title;
        $this->description = (string) $form->description;
        $this->points = (string) $form->pointValue();
        $this->pointsTiming = $form->points_timing->value;
        $this->allowPaste = $form->allow_paste;
        $this->questions = $form->questions ? SaveForm::normalize($form->questions) : [];

        if ($this->questions === []) {
            $this->addQuestion();
        }
    }

    public function addQuestion(string $type = 'choice'): void
    {
        if ($this->frozen() || count($this->questions) >= Form::MAX_QUESTIONS) {
            return;
        }

        $type = FormQuestionType::tryFrom($type) ?? FormQuestionType::Choice;

        $this->questions[] = [
            'type' => $type->value,
            'prompt' => '',
            'required' => true,
            'options' => $type->hasOptions() ? ['', ''] : [],
        ];
    }

    public function removeQuestion(int $index): void
    {
        if ($this->frozen()) {
            return;
        }

        unset($this->questions[$index]);

        $this->questions = array_values($this->questions);
    }

    /**
     * Swap a question with its neighbour: -1 moves it up, 1 moves it down.
     */
    public function moveQuestion(int $index, int $offset): void
    {
        $target = $index + ($offset < 0 ? -1 : 1);

        if ($this->frozen() || ! isset($this->questions[$index], $this->questions[$target])) {
            return;
        }

        [$this->questions[$index], $this->questions[$target]] = [$this->questions[$target], $this->questions[$index]];
    }

    /**
     * A question switched to a choice type starts with the two blank options it needs.
     */
    public function updatedQuestions(mixed $value, ?string $key = null): void
    {
        [$index, $field] = array_pad(explode('.', (string) $key), 2, null);

        if ($field !== 'type' || ! isset($this->questions[$index]) || ! FormQuestionType::tryFrom((string) $value)?->hasOptions()) {
            return;
        }

        $options = array_values((array) ($this->questions[$index]['options'] ?? []));

        $this->questions[$index]['options'] = array_pad($options, FormQuestionType::MIN_OPTIONS, '');
    }

    public function addOption(int $index): void
    {
        if (! $this->frozen() && isset($this->questions[$index]) && count($this->questions[$index]['options']) < FormQuestionType::MAX_OPTIONS) {
            $this->questions[$index]['options'][] = '';
        }
    }

    public function removeOption(int $index, int $option): void
    {
        if ($this->frozen() || ! isset($this->questions[$index]['options'][$option]) || count($this->questions[$index]['options']) <= FormQuestionType::MIN_OPTIONS) {
            return;
        }

        unset($this->questions[$index]['options'][$option]);

        $this->questions[$index]['options'] = array_values($this->questions[$index]['options']);
    }

    public function save(SaveForm $saveForm): void
    {
        $form = $this->persist($saveForm);

        session()->put('toast', $form->isDraft() ? 'Rascunho salvo.' : 'Formulário atualizado.');

        $this->returnToClassroom();
    }

    public function saveAndPublish(SaveForm $saveForm, PublishForm $publishForm): void
    {
        $form = $this->persist($saveForm);

        $publishForm->handle($this->user(), $form);

        session()->put('toast', 'Formulário publicado no mural.');
        session()->put('toast-link', route('forms.show', $form));

        $this->returnToClassroom();
    }

    public function render(): View
    {
        $classroom = $this->classroom();

        Gate::authorize('manage', $classroom);

        $form = $this->form($classroom);

        return view('livewire.forms.editor', [
            'classroom' => $classroom,
            'isDraft' => $form === null || $form->isDraft(),
            'frozen' => $this->frozen(),
            'types' => FormQuestionType::cases(),
            'maxQuestions' => Form::MAX_QUESTIONS,
            'maxOptions' => FormQuestionType::MAX_OPTIONS,
            'minOptions' => FormQuestionType::MIN_OPTIONS,
        ]);
    }

    private function persist(SaveForm $saveForm): Form
    {
        $classroom = $this->classroom();

        Gate::authorize('manage', $classroom);

        $form = $this->form($classroom);

        // With answers on file the questions shown are read-only, so whatever the browser sends for them is ignored.
        $frozen = $this->frozen();

        $this->validate([
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'points' => ['required', 'integer', 'between:0,'.PointRule::MAX_POINTS],
            'pointsTiming' => ['required', Rule::enum(PointTiming::class)],
            'allowPaste' => ['boolean'],
            ...($frozen ? [] : $this->questionRules()),
        ], [
            'questions.*.options.*.distinct' => 'As alternativas de uma pergunta precisam ser diferentes.',
            'questions.*.required.boolean' => 'Marque se a pergunta é obrigatória.',
            'questions.list' => 'Revise as perguntas.',
            'questions.*.options.list' => 'Revise as alternativas.',
        ], [
            'title' => 'título',
            'description' => 'descrição',
            'points' => 'SenaCoins',
            'pointsTiming' => 'quando dar os SenaCoins',
            'allowPaste' => 'copiar e colar',
            'questions' => 'perguntas',
            'questions.*.type' => 'tipo',
            'questions.*.prompt' => 'pergunta',
            'questions.*.options' => 'alternativas',
            'questions.*.options.*' => 'alternativa',
        ]);

        $form = $saveForm->handle(
            $this->user(),
            $classroom,
            $form,
            [
                'title' => $this->title,
                'description' => $this->description ?: null,
                'allow_paste' => $this->allowPaste,
                'points' => (int) $this->points,
                'points_timing' => PointTiming::from($this->pointsTiming),
            ],
            $frozen ? $form->questions : $this->questions,
        );

        $this->formId = $form->id;

        return $form;
    }

    /**
     * Options are only required for the questions of a choice type, so their rules are built per question.
     *
     * @return array<string, list<mixed>>
     */
    private function questionRules(): array
    {
        $rules = [
            'questions' => ['required', 'list', 'min:1', 'max:'.Form::MAX_QUESTIONS],
            'questions.*' => ['array:type,prompt,required,options'],
            'questions.*.type' => ['required', Rule::enum(FormQuestionType::class)],
            'questions.*.prompt' => ['required', 'string', 'max:1000'],
            'questions.*.required' => ['boolean'],
        ];

        foreach ($this->questions as $index => $question) {
            $type = is_array($question) ? FormQuestionType::tryFrom((string) ($question['type'] ?? '')) : null;

            if ($type?->hasOptions()) {
                $rules["questions.{$index}.options"] = ['required', 'list', 'min:'.FormQuestionType::MIN_OPTIONS, 'max:'.FormQuestionType::MAX_OPTIONS];
                $rules["questions.{$index}.options.*"] = ['required', 'string', 'max:300', 'distinct:ignore_case'];
            }
        }

        return $rules;
    }

    private function frozen(): bool
    {
        return $this->formId !== null && Form::query()->whereKey($this->formId)->has('responses')->exists();
    }

    private function returnToClassroom(): void
    {
        $this->redirect(route('classrooms.show', [$this->classroomId, 'aba' => 'formularios']), navigate: true);
    }

    private function form(Classroom $classroom): ?Form
    {
        return $this->formId ? Form::query()->where('classroom_id', $classroom->id)->findOrFail($this->formId) : null;
    }

    private function classroom(): Classroom
    {
        return Classroom::findOrFail($this->classroomId);
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
