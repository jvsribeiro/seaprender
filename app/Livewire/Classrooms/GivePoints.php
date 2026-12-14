<?php

namespace App\Livewire\Classrooms;

use App\Actions\Classrooms\ManageRewards;
use App\Enums\EnrollmentStatus;
use App\Enums\PointRule;
use App\Enums\UserRole;
use App\Models\Classroom;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * "Dar SenaCoins": the teacher marks students and gives a ready-made reason or any other value with one click.
 *
 * It lives in a dialog of the classroom page, so it opens from every tab.
 */
class GivePoints extends Component
{
    private const MAX_PRESETS = 12;

    #[Locked]
    public Classroom $classroom;

    #[Locked]
    public string $operationId;

    /** @var list<int|string> */
    public array $selectedStudents = [];

    public string $customPoints = '';

    public string $customReason = '';

    public string $presetLabel = '';

    public string $presetPoints = '';

    public function mount(Classroom $classroom): void
    {
        Gate::authorize('manage', $classroom);

        $this->classroom = $classroom;
        $this->operationId = (string) Str::uuid();
    }

    /**
     * The shortcut next to a student opens the dialog with only that student marked.
     */
    #[On('give-points-to')]
    public function pick(int $studentId): void
    {
        $this->selectedStudents = [(string) $studentId];
        $this->resetValidation();
    }

    /**
     * Give a ready-made reason to every marked student.
     */
    public function awardPreset(int $index, ManageRewards $rewards): void
    {
        Gate::authorize('manage', $this->classroom);

        $preset = $this->classroom->pointPresets()[$index] ?? abort(404);

        $this->give($rewards, (int) $preset['points'], $preset['label']);
    }

    /**
     * Give any other value, with the reason the teacher types.
     */
    public function awardCustom(ManageRewards $rewards): void
    {
        Gate::authorize('manage', $this->classroom);

        $data = $this->validate([
            'customPoints' => ['required', 'integer', 'between:1,'.PointRule::MAX_POINTS],
            'customReason' => ['required', 'string', 'max:160'],
        ], [], ['customPoints' => 'SenaCoins', 'customReason' => 'motivo']);

        $this->give($rewards, (int) $data['customPoints'], trim($data['customReason']));
        $this->reset('customPoints', 'customReason');
    }

    public function addPreset(ManageRewards $rewards): void
    {
        Gate::authorize('manage', $this->classroom);

        $data = $this->validate([
            'presetLabel' => ['required', 'string', 'max:60'],
            'presetPoints' => ['required', 'integer', 'between:1,'.PointRule::MAX_POINTS],
        ], [], ['presetLabel' => 'motivo', 'presetPoints' => 'SenaCoins']);

        $presets = $this->classroom->pointPresets();

        if (count($presets) >= self::MAX_PRESETS) {
            $this->addError('presetLabel', 'O limite é de '.self::MAX_PRESETS.' motivos. Remova um antes de criar outro.');

            return;
        }

        $rewards->savePresets($this->user(), $this->classroom, [...$presets, ['label' => trim($data['presetLabel']), 'points' => (int) $data['presetPoints']]]);

        $this->classroom->refresh();
        $this->reset('presetLabel', 'presetPoints');
    }

    public function removePreset(int $index, ManageRewards $rewards): void
    {
        Gate::authorize('manage', $this->classroom);

        $presets = $this->classroom->pointPresets();
        abort_unless(array_key_exists($index, $presets), 404);
        unset($presets[$index]);

        $rewards->savePresets($this->user(), $this->classroom, array_values($presets));

        $this->classroom->refresh();
    }

    public function render(): View
    {
        Gate::authorize('manage', $this->classroom);

        $classroomId = $this->classroom->id;

        return view('livewire.classrooms.give-points', [
            'presets' => $this->classroom->pointPresets(),
            'students' => User::query()
                ->where('role', UserRole::Student)
                ->whereHas('enrollments', fn ($query) => $query->where('classroom_id', $classroomId)->where('status', EnrollmentStatus::Active))
                ->orderBy('name')->orderBy('id')->get(['id', 'name']),
            'balances' => DB::table('classroom_point_entries')->where('classroom_id', $classroomId)
                ->select('user_id')->selectRaw('sum(amount) as balance')->groupBy('user_id')->pluck('balance', 'user_id'),
        ]);
    }

    private function give(ManageRewards $rewards, int $points, string $reason): void
    {
        $data = $this->validate(
            ['selectedStudents' => ['required', 'array', 'max:300'], 'selectedStudents.*' => ['integer', 'min:1']],
            ['selectedStudents.required' => 'Marque pelo menos um aluno.'],
            ['selectedStudents' => 'alunos'],
        );

        $awarded = $rewards->awardMany(
            $this->user(),
            $this->classroom,
            array_map(intval(...), $data['selectedStudents']),
            $points,
            $reason,
            $this->operationId,
        );

        $this->operationId = (string) Str::uuid();
        $this->reset('selectedStudents');
        $this->dispatch('sfx', sound: 'coin');
        $this->dispatch('toast', message: "+{$points} SenaCoins para ".($awarded === 1 ? '1 aluno.' : "{$awarded} alunos."));
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
