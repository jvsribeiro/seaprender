<?php

namespace App\Livewire\Classrooms;

use App\Actions\Aptitudes\AcknowledgeFeedback;
use App\Actions\Aptitudes\RemoveAssessment;
use App\Actions\Aptitudes\ReopenTrail;
use App\Actions\Aptitudes\SaveAssessment;
use App\Actions\Aptitudes\SaveFinalReview;
use App\Enums\AptitudeLevel;
use App\Models\Aptitude;
use App\Models\Assessment;
use App\Models\Classroom;
use App\Models\FinalReview;
use App\Models\User;
use App\Support\AptitudeTrail;
use App\Support\ClassroomProgress;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The trail of one student. The student reads it and confirms what they read; the teacher also writes on it.
 */
class StudentTrail extends Component
{
    #[Locked]
    public Classroom $classroom;

    #[Locked]
    public int $studentId;

    /** Which form is open: "assessment", "review" or none. */
    #[Locked]
    public string $writing = '';

    /** The assessment being corrected. Null while the teacher writes a new one. */
    #[Locked]
    public ?int $assessmentId = null;

    public string $title = '';

    public string $assessedOn = '';

    /** @var array<int, string> Level of each aptitude, keyed by aptitude id. Blank means that it was not seen. */
    public array $levels = [];

    public string $comment = '';

    public string $nextStep = '';

    public string $opinion = '';

    public function mount(Classroom $classroom, int $studentId): void
    {
        $this->classroom = $classroom;
        $this->studentId = $studentId;
    }

    /**
     * Open the form for a new assessment, or with the one to correct.
     */
    public function assess(?int $assessmentId = null): void
    {
        Gate::authorize('manageTrail', $this->classroom);

        $this->clearForm();

        $assessment = $assessmentId === null ? null : $this->assessment($assessmentId)->load('aptitudes');
        $levels = array_map(fn (AptitudeLevel $level): string => (string) $level->value, $assessment?->levels() ?? []);

        $this->assessmentId = $assessment?->id;
        $this->title = $assessment?->title ?? ($this->classroom->assessments()->where('user_id', $this->studentId)->exists() ? '' : 'Ponto de partida');
        $this->assessedOn = ($assessment?->assessed_on ?? today())->toDateString();
        $this->comment = (string) $assessment?->comment;
        $this->nextStep = (string) $assessment?->next_step;
        $this->levels = $levels + array_fill_keys($this->classroom->aptitudes()->inUse()->pluck('id')->all(), '');
        $this->writing = 'assessment';
    }

    public function writeReview(): void
    {
        Gate::authorize('manageTrail', $this->classroom);

        $this->clearForm();

        $review = $this->review();

        $this->opinion = (string) $review?->opinion;
        $this->nextStep = (string) $review?->next_step;
        $this->writing = 'review';
    }

    public function cancel(): void
    {
        $this->closeForm(match (true) {
            $this->writing === 'review' => 'relatorio-final',
            $this->assessmentId !== null => "avaliacao-{$this->assessmentId}",
            default => 'trilha-do-aluno',
        });
    }

    public function saveAssessment(SaveAssessment $saveAssessment): void
    {
        Gate::authorize('manageTrail', $this->classroom);

        $this->validate([
            'title' => ['required', 'string', 'max:160'],
            'assessedOn' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'levels' => ['array'],
            'levels.*' => ['nullable', Rule::enum(AptitudeLevel::class)],
            'comment' => ['nullable', 'string', 'max:2000'],
            'nextStep' => ['nullable', 'string', 'max:500'],
        ], [
            'assessedOn.date_format' => 'Informe uma data válida.',
            'assessedOn.before_or_equal' => 'A data não pode estar no futuro.',
        ], [
            'title' => 'o que foi avaliado',
            'assessedOn' => 'data',
            'levels.*' => 'nível',
            'comment' => 'comentário',
            'nextStep' => 'próximo passo',
        ]);

        $assessment = $saveAssessment->handle(
            $this->user(),
            $this->classroom,
            $this->studentId,
            $this->assessmentId === null ? null : $this->assessment($this->assessmentId),
            ['title' => $this->title, 'assessed_on' => $this->assessedOn, 'comment' => $this->comment, 'next_step' => $this->nextStep],
            array_map(intval(...), array_filter($this->levels, filled(...))),
        );

        $this->dispatch('toast', message: $this->assessmentId === null ? 'Avaliação salva. O aluno recebe um aviso.' : 'Avaliação corrigida.');
        $this->closeForm("avaliacao-{$assessment->id}");
    }

    public function removeAssessment(int $assessmentId, RemoveAssessment $removeAssessment): void
    {
        Gate::authorize('manageTrail', $this->classroom);

        $removeAssessment->handle($this->user(), $this->assessment($assessmentId));

        $this->closeForm('caminho');
        $this->dispatch('toast', message: 'Avaliação apagada.');
    }

    public function saveReview(SaveFinalReview $saveFinalReview): void
    {
        Gate::authorize('manageTrail', $this->classroom);

        $this->validate([
            'opinion' => ['required', 'string', 'max:4000'],
            'nextStep' => ['nullable', 'string', 'max:500'],
        ], [], ['opinion' => 'parecer final', 'nextStep' => 'para seguir em frente']);

        $saveFinalReview->handle($this->user(), $this->classroom, $this->studentId, $this->opinion, $this->nextStep);

        $this->closeForm('relatorio-final');
        $this->dispatch('toast', message: 'Relatório final salvo. O aluno já pode ver.');
    }

    public function reopen(ReopenTrail $reopenTrail): void
    {
        Gate::authorize('manageTrail', $this->classroom);

        if ($review = $this->review()) {
            $reopenTrail->handle($this->user(), $review);
            $this->dispatch('toast', message: 'Trilha reaberta. O relatório voltou a ser parcial.');
        }

        // An assessment the delivered report held back stays in the form, ready to be saved now.
        $this->resetValidation();
        $this->dispatch('focus-on', id: 'relatorio-final');
    }

    /**
     * The student confirms that they read an assessment, in the version that was on their screen.
     */
    public function acknowledge(int $assessmentId, string $version, AcknowledgeFeedback $acknowledgeFeedback): void
    {
        $this->dispatch('focus-on', id: "avaliacao-{$assessmentId}");

        $acknowledgeFeedback->handle($this->user(), $this->assessment($assessmentId), $version);

        $this->dispatch('toast', message: 'Leitura confirmada.');
    }

    public function acknowledgeReview(string $version, AcknowledgeFeedback $acknowledgeFeedback): void
    {
        $this->dispatch('focus-on', id: 'relatorio-final');

        $review = $this->review();

        if ($review === null) {
            $this->addError('review', 'O professor reabriu a sua trilha. O relatório final volta quando ele terminar.');

            return;
        }

        $acknowledgeFeedback->handle($this->user(), $review, $version);

        $this->dispatch('toast', message: 'Leitura confirmada.');
    }

    public function render(): View
    {
        Gate::authorize('viewTrail', [$this->classroom, $this->studentId]);

        $canManage = Gate::allows('manageTrail', $this->classroom);

        return view('livewire.classrooms.student-trail', [
            ...AptitudeTrail::forStudent($this->classroom, $this->studentId),
            'student' => ClassroomProgress::students($this->classroom)->findOrFail($this->studentId),
            'isOwn' => Auth::id() === $this->studentId,
            'canManage' => $canManage,
            'fields' => $this->writing === 'assessment' && $canManage ? $this->fields() : [],
        ]);
    }

    private function clearForm(): void
    {
        $this->reset('writing', 'assessmentId', 'title', 'assessedOn', 'levels', 'comment', 'nextStep', 'opinion');
        $this->resetValidation();
    }

    /**
     * Close the form, or whatever the button just did away with, and say where on the page the keyboard goes on from.
     */
    private function closeForm(string $next): void
    {
        $this->clearForm();
        $this->dispatch('focus-on', id: $next);
    }

    /**
     * The aptitudes of the open form. A new assessment also shows the latest level of each one.
     *
     * @return list<array{aptitude: Aptitude, previous: ?AptitudeLevel}>
     */
    private function fields(): array
    {
        $previous = $this->assessmentId === null
            ? AptitudeTrail::latestLevels($this->classroom, [$this->studentId])[$this->studentId] ?? []
            : [];

        return $this->classroom->aptitudes()->whereKey(array_filter(array_keys($this->levels), is_int(...)))
            ->orderBy('position')->orderBy('id')->get()
            ->map(fn (Aptitude $aptitude): array => ['aptitude' => $aptitude, 'previous' => $previous[$aptitude->id] ?? null])
            ->all();
    }

    private function assessment(int $assessmentId): Assessment
    {
        return $this->classroom->assessments()->where('user_id', $this->studentId)->findOrFail($assessmentId);
    }

    private function review(): ?FinalReview
    {
        return $this->classroom->finalReviews()->where('user_id', $this->studentId)->first();
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
