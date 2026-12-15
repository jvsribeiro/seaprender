<?php

namespace App\Livewire\Forms;

use App\Actions\Forms\SubmitFormResponse;
use App\Enums\FormQuestionType;
use App\Enums\PointTiming;
use App\Models\Form;
use App\Models\User;
use App\Support\FormFile;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

#[Title('Formulário')]
class Respond extends Component
{
    use WithFileUploads;

    #[Locked]
    public Form $form;

    /** @var array<int, mixed> Answer of each question, keyed by question position. */
    public array $answers = [];

    /** @var array<int, mixed> What the browser counted in each text field. Only used to flag possible pasting. */
    public array $typing = [];

    /** @var array<int, mixed> File of each question that asks for one, keyed by question position. */
    public array $files = [];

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

            if ($type === FormQuestionType::File) {
                $this->files[$index] = null;
            }
        }
    }

    /**
     * A file the form does not take is refused as soon as it arrives, before the student sends the answers. The browser
     * empties the field too, so nobody sends an optional question believing that the file went along.
     */
    public function updatedFiles(mixed $file, ?string $key = null): void
    {
        $index = (int) $key;
        $problem = $file instanceof UploadedFile ? FormFile::problem($file) : null;

        $this->resetErrorBag(["files.{$index}", "answers.{$index}"]);

        if ($problem !== null) {
            $this->removeFile($index);
            $this->addError("files.{$index}", $problem);
            $this->dispatch('file-refused', index: $index);
        }
    }

    public function removeFile(int $index): void
    {
        $file = $this->files[$index] ?? null;

        if ($file instanceof TemporaryUploadedFile) {
            $file->delete();
        }

        $this->files[$index] = null;
    }

    public function submit(SubmitFormResponse $submitFormResponse): void
    {
        Gate::authorize('view', $this->form->classroom);

        abort_unless(! $this->form->isDraft() && $this->user()->isStudent(), 403);

        $response = $submitFormResponse->handle($this->user(), $this->form, $this->answers, $this->typing, $this->files);

        // The sent files are already in the folder of the form.
        array_map($this->removeFile(...), array_keys($this->files));

        $this->dispatch('activities-changed');

        $later = $this->form->points_timing === PointTiming::Later;
        $points = $response->wasRecentlyCreated && ! $later ? $this->form->pointValue() : 0;
        $this->dispatch('sfx', sound: $points > 0 ? 'coin' : 'success');
        if ($points > 0) {
            $this->dispatch('points-earned');
        }

        $this->dispatch('toast', message: match (true) {
            $response->wasRecentlyCreated && $later && $this->form->pointValue() > 0 => 'Respostas enviadas. O professor dá os SenaCoins depois de ler.',
            $points === 1 => 'Respostas enviadas. Você ganhou 1 SenaCoin.',
            $points > 1 => "Respostas enviadas. Você ganhou {$points} SenaCoins.",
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
            'uploads' => collect($this->form->questions)->where('type', FormQuestionType::File->value)->keys()
                ->map(fn (int $index): string => "files.{$index}")->prepend('submit')->implode(','),
        ])->title($this->form->title);
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
