<?php

namespace App\Livewire\Classrooms;

use App\Actions\Classrooms\ChangeClassroomStatus;
use App\Actions\Classrooms\DeleteClassroom;
use App\Actions\Classrooms\EnrollStudent;
use App\Actions\Classrooms\ImportStudents;
use App\Actions\Classrooms\RegenerateEnrollmentCode;
use App\Actions\Classrooms\RemoveStudent;
use App\Actions\Classrooms\ReviewEnrollment;
use App\Actions\RecordAuditLog;
use App\Actions\Users\IssueTemporaryPassword;
use App\Enums\ClassroomStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\UserRole;
use App\Models\Classroom;
use App\Models\User;
use App\Support\AptitudeTrail;
use App\Support\ClassroomProgress;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Title('Turma')]
class Show extends Component
{
    use WithFileUploads, WithPagination;

    #[Locked]
    public Classroom $classroom;

    #[Url(as: 'aba', except: 'mural', history: true)]
    public string $tab = 'mural';

    public ?string $temporaryPassword = null;

    public ?string $temporaryPasswordOwner = null;

    public string $studentName = '';

    public string $studentEmail = '';

    /** @var UploadedFile|null */
    public $csv = null;

    /** @var array{enrolled: int, skipped: int, errors: list<string>}|null */
    public ?array $importResult = null;

    /** Name of the class typed by the teacher to confirm that it is deleted for good. */
    public string $deleteConfirmation = '';

    public function mount(Classroom $classroom, RecordAuditLog $recordAuditLog): void
    {
        Gate::authorize('view', $classroom);

        $this->classroom = $classroom;

        $user = $this->user();

        if ($user->isStudent() && Cache::add("classroom-viewed:{$user->id}:{$classroom->id}", true, now()->addHour())) {
            $recordAuditLog->handle($user, 'classroom.viewed', $classroom, ['title' => $classroom->name]);
        }
    }

    public function addStudent(EnrollStudent $enrollStudent): void
    {
        $this->authorizeManagement();

        $this->validate([
            'studentName' => ['required', 'string', 'max:255'],
            'studentEmail' => ['required', 'string', 'email', 'max:255'],
        ], [], ['studentName' => 'nome', 'studentEmail' => 'e-mail']);

        $enrolled = $enrollStudent->handle($this->user(), $this->classroom, $this->studentName, $this->studentEmail);

        $this->reset('studentName', 'studentEmail');
        $this->dispatch('toast', message: $enrolled ? 'Aluno matriculado.' : 'Esse e-mail já está na turma.');
    }

    public function importStudents(ImportStudents $importStudents): void
    {
        $this->authorizeManagement();

        $this->validate(['csv' => ['required', 'file', 'mimes:csv,txt', 'max:1024']], [], ['csv' => 'arquivo']);

        $this->importResult = $importStudents->handle($this->user(), $this->classroom, $this->csv->getRealPath());

        $this->reset('csv');
    }

    public function removeStudent(int $enrollmentId, RemoveStudent $removeStudent): void
    {
        Gate::authorize('manage', $this->classroom);

        $removeStudent->handle($this->user(), $this->classroom->activeEnrollments()->findOrFail($enrollmentId));

        $this->dispatch('toast', message: 'Aluno removido da turma.');
    }

    public function reviewEnrollment(int $enrollmentId, bool $approve, ReviewEnrollment $review): void
    {
        $changed = $review->handle($this->user(), $this->classroom, $enrollmentId, $approve);

        $this->dispatch('toast', message: match (true) {
            ! $changed => 'Esse pedido já foi analisado.',
            $approve => 'Entrada aprovada. O aluno já pode abrir a turma.',
            default => 'Pedido recusado.',
        });
    }

    /**
     * Approve every request waiting in the classroom, for the day the whole class asks to enter at once.
     * Accounts that stopped being students wait for a decision one by one.
     */
    public function approveAll(ReviewEnrollment $review): void
    {
        Gate::authorize('manage', $this->classroom);

        $approved = $this->classroom->pendingEnrollments()
            ->whereRelation('user', 'role', UserRole::Student)
            ->pluck('id')
            ->filter(fn (int $enrollmentId): bool => $review->handle($this->user(), $this->classroom, $enrollmentId, true))
            ->count();

        $this->dispatch('toast', message: match ($approved) {
            0 => 'Nenhum pedido esperando.',
            1 => '1 entrada aprovada.',
            default => "{$approved} entradas aprovadas.",
        });
    }

    public function resetStudentPassword(int $enrollmentId, IssueTemporaryPassword $issueTemporaryPassword): void
    {
        Gate::authorize('manage', $this->classroom);

        $student = $this->classroom->activeEnrollments()->findOrFail($enrollmentId)->user;

        abort_unless($student->isStudent(), 403);

        if ($student->enrollments()->activeWithOtherTeachers($this->classroom->teacher_id)->exists()) {
            throw ValidationException::withMessages(['classroom' => "{$student->name} também estuda com outros professores. Peça à administração para gerar a nova senha."]);
        }

        $this->temporaryPassword = $issueTemporaryPassword->handle($this->user(), $student);
        $this->temporaryPasswordOwner = $student->name;
    }

    public function clearTemporaryPassword(): void
    {
        $this->reset('temporaryPassword', 'temporaryPasswordOwner');
    }

    public function regenerateCode(RegenerateEnrollmentCode $regenerateEnrollmentCode): void
    {
        $this->authorizeManagement();

        $regenerateEnrollmentCode->handle($this->user(), $this->classroom);

        $this->dispatch('toast', message: 'Novo código gerado. O anterior parou de funcionar.');
    }

    public function toggleArchived(ChangeClassroomStatus $changeClassroomStatus): void
    {
        Gate::authorize('oversee', $this->classroom);

        $status = $this->classroom->isActive() ? ClassroomStatus::Archived : ClassroomStatus::Active;

        $changeClassroomStatus->handle($this->user(), $this->classroom, $status);

        $this->dispatch('toast', message: $status === ClassroomStatus::Active ? 'Turma reaberta.' : 'Turma encerrada. Os alunos ainda veem tudo, sem poder responder.');
    }

    /**
     * Delete a closed class for good. The teacher or the administrator types its name to confirm.
     */
    public function deleteClassroom(DeleteClassroom $deleteClassroom): void
    {
        Gate::authorize('oversee', $this->classroom);

        if (trim($this->deleteConfirmation) !== $this->classroom->name) {
            $this->addError('deleteConfirmation', 'Digite o nome da turma exatamente como aparece acima.');

            return;
        }

        $deleteClassroom->handle($this->user(), $this->classroom);

        session()->put('toast', 'Turma excluída.');
        $this->redirectRoute('classrooms.index', navigate: true);
    }

    public function render(): View
    {
        Gate::authorize('view', $this->classroom);

        $canManage = Gate::allows('manage', $this->classroom);
        $canOversee = Gate::allows('oversee', $this->classroom);
        $reports = ['alunos' => 'Alunos', 'acessos' => 'Acessos', 'auditoria' => 'Auditoria'];

        // Somebody who studied here and became a teacher keeps the enrollment, but only students have a trail.
        $trail = $this->classroom->trail_enabled && ($canOversee || $this->user()->isStudent()) ? ['trilha' => 'Trilha'] : [];

        // The administrator only looks after the class, so they get the reports and none of the activities.
        $tabs = $canOversee && ! $canManage ? ['progresso' => 'Progresso', ...$trail, ...$reports] : [
            'mural' => 'Mural',
            'progresso' => 'Progresso',
            ...$trail,
            'quizzes' => 'Quizzes',
            'formularios' => 'Formulários',
            'se-pergunta' => 'Se Pergunta',
            'loja' => 'Lojinha',
            ...($canManage ? ['ferramentas' => 'Ferramentas', 'aprovacao' => 'Aprovação de alunos', ...$reports] : []),
        ];
        $activeTab = array_key_exists($this->tab, $tabs) ? $this->tab : array_key_first($tabs);

        return view('livewire.classrooms.show', [
            'canManage' => $canManage,
            'canOversee' => $canOversee,
            'theme' => $this->classroom->theme(),
            'tabs' => $tabs,
            'activeTab' => $activeTab,
            'withoutReport' => $canOversee && $this->classroom->isActive() && $this->classroom->trail_enabled ? AptitudeTrail::waitingForReview($this->classroom) : 0,
            'pendingCount' => $canManage ? $this->classroom->pendingEnrollments()->count() : 0,
            'requests' => $activeTab === 'aprovacao' && $canManage
                ? $this->classroom->pendingEnrollments()->with('user:id,name,email')->oldest('id')->paginate(20, pageName: 'solicitacoes')
                : null,
            'rejectedRequests' => $activeTab === 'aprovacao' && $canManage
                ? $this->classroom->enrollments()->where('status', EnrollmentStatus::Rejected)->with('user:id,name,email')
                    ->latest('updated_at')->latest('id')->paginate(10, pageName: 'recusados')
                : null,
            'progressTotals' => $activeTab === 'alunos' ? ClassroomProgress::totals($this->classroom) : null,
            'enrollments' => $activeTab === 'alunos'
                ? $this->classroom->activeEnrollments()
                    ->with(['user' => function ($relation) {
                        $students = $relation->getQuery()->select(['users.id', 'users.name', 'users.email']);
                        ClassroomProgress::addCounts($students, $this->classroom);
                        $students->withExists(['enrollments as studies_with_other_teachers' => fn ($enrollments) => $enrollments->activeWithOtherTeachers($this->classroom->teacher_id)]);
                    }])
                    ->join('users', 'users.id', '=', 'enrollments.user_id')
                    ->select('enrollments.*')
                    ->orderBy('users.name')
                    ->paginate(25, pageName: 'alunos')
                : null,
        ])->title($this->classroom->name);
    }

    /**
     * @throws ValidationException
     */
    private function authorizeManagement(): void
    {
        Gate::authorize('manage', $this->classroom);

        if (! $this->classroom->isActive()) {
            throw ValidationException::withMessages(['classroom' => 'Reative a turma para fazer esta alteração.']);
        }
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
