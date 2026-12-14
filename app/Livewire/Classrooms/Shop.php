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
use Livewire\Component;
use Livewire\WithPagination;

class Shop extends Component
{
    use WithPagination;

    #[Locked]
    public Classroom $classroom;

    #[Locked]
    public string $operationId;

    public string $studentId = '';

    public string $points = '';

    public string $reason = '';

    public string $rewardTitle = '';

    public string $description = '';

    public string $cost = '';

    public string $stock = '';

    /** @var array<string, int|string> Points of each automatic rule, keyed by PointRule value. */
    public array $rules = [];

    /** @var list<int|string> */
    public array $selectedStudents = [];

    public string $presetLabel = '';

    public string $presetPoints = '';

    private const MAX_PRESETS = 12;

    public function mount(Classroom $classroom): void
    {
        Gate::authorize('view', $classroom);

        $this->classroom = $classroom;
        $this->operationId = (string) Str::uuid();
        $this->rules = $classroom->pointRules();
    }

    public function setShopOpen(bool $open, ManageRewards $rewards): void
    {
        $rewards->setShopOpen($this->user(), $this->classroom, $open);

        $this->classroom->refresh();
        $this->dispatch('toast', message: $open ? 'Lojinha liberada. A turma já pode resgatar.' : 'Lojinha fechada para resgates.');
    }

    public function saveRules(ManageRewards $rewards): void
    {
        Gate::authorize('manage', $this->classroom);

        $data = $this->validate(
            ['rules' => ['required', 'array'], 'rules.*' => ['required', 'integer', 'between:0,'.PointRule::MAX_POINTS]],
            [],
            ['rules.*' => 'pontos'],
        );

        $rewards->saveRules($this->user(), $this->classroom, $data['rules']);

        $this->rules = $this->classroom->refresh()->pointRules();
        $this->dispatch('toast', message: 'Pontos automáticos salvos.');
    }

    /**
     * Give a ready-made reason to every selected student with one click.
     */
    public function awardPreset(int $index, ManageRewards $rewards): void
    {
        Gate::authorize('manage', $this->classroom);

        $preset = $this->classroom->pointPresets()[$index] ?? abort(404);

        $data = $this->validate(
            ['selectedStudents' => ['required', 'array', 'max:300'], 'selectedStudents.*' => ['integer', 'min:1']],
            ['selectedStudents.required' => 'Marque pelo menos um aluno.'],
            ['selectedStudents' => 'alunos'],
        );

        $awarded = $rewards->awardMany(
            $this->user(),
            $this->classroom,
            array_map(intval(...), $data['selectedStudents']),
            (int) $preset['points'],
            $preset['label'],
            $this->operationId,
        );

        $this->operationId = (string) Str::uuid();
        $this->reset('selectedStudents');
        $this->dispatch('toast', message: "+{$preset['points']} pontos para ".($awarded === 1 ? '1 aluno.' : "{$awarded} alunos."));
    }

    public function addPreset(ManageRewards $rewards): void
    {
        Gate::authorize('manage', $this->classroom);

        $data = $this->validate([
            'presetLabel' => ['required', 'string', 'max:60'],
            'presetPoints' => ['required', 'integer', 'between:1,'.PointRule::MAX_POINTS],
        ], [], ['presetLabel' => 'motivo', 'presetPoints' => 'pontos']);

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

    public function award(ManageRewards $rewards): void
    {
        Gate::authorize('manage', $this->classroom);

        $data = $this->validate([
            'studentId' => ['required', 'integer', 'min:1'],
            'points' => ['required', 'integer', 'between:1,1000'],
            'reason' => ['required', 'string', 'max:160'],
        ], [], ['studentId' => 'aluno', 'points' => 'pontos', 'reason' => 'motivo']);

        $rewards->award($this->user(), $this->classroom, (int) $data['studentId'], (int) $data['points'], $data['reason'], $this->operationId);

        $this->operationId = (string) Str::uuid();
        $this->reset('studentId', 'points', 'reason');
        $this->dispatch('toast', message: 'Pontos concedidos.');
    }

    public function createReward(ManageRewards $rewards): void
    {
        Gate::authorize('manage', $this->classroom);

        $data = $this->validate([
            'rewardTitle' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
            'cost' => ['required', 'integer', 'between:1,10000'],
            'stock' => ['required', 'integer', 'between:1,1000'],
        ], [], ['rewardTitle' => 'nome do brinde', 'description' => 'descrição', 'cost' => 'custo', 'stock' => 'estoque']);

        $rewards->create($this->user(), $this->classroom, [
            'title' => $data['rewardTitle'],
            'description' => $data['description'] ?: null,
            'cost' => (int) $data['cost'],
            'stock' => (int) $data['stock'],
        ]);

        $this->reset('rewardTitle', 'description', 'cost', 'stock');
        $this->dispatch('toast', message: 'Brinde disponível na lojinha.');
    }

    public function setRewardEnabled(int $rewardId, bool $enabled, ManageRewards $rewards): void
    {
        $rewards->setEnabled($this->user(), $this->classroom, $rewardId, $enabled);
    }

    public function redeem(int $rewardId, ManageRewards $rewards): void
    {
        $rewards->redeem($this->user(), $this->classroom, $rewardId, $this->operationId);

        $this->operationId = (string) Str::uuid();
        $this->dispatch('toast', message: 'Resgate solicitado.');
    }

    public function settle(int $redemptionId, bool $delivered, ManageRewards $rewards): void
    {
        $rewards->settle($this->user(), $this->classroom, $redemptionId, $delivered);
    }

    public function render(ManageRewards $rewards): View
    {
        Gate::authorize('view', $this->classroom);

        $canManage = Gate::allows('manage', $this->classroom);
        $entries = $rewards->entries($this->classroom, $this->user()->id);
        $classroomId = $this->classroom->id;
        $rules = $this->classroom->pointRules();

        return view('livewire.classrooms.shop', [
            'canManage' => $canManage,
            'shopOpen' => $this->classroom->shop_open,
            'ruleCases' => PointRule::cases(),
            'earnRules' => array_filter(PointRule::cases(), fn (PointRule $rule) => $rules[$rule->value] > 0),
            'rulePoints' => $rules,
            'presets' => $canManage ? $this->classroom->pointPresets() : [],
            'balances' => $canManage
                ? DB::table('classroom_point_entries')->where('classroom_id', $classroomId)
                    ->select('user_id')->selectRaw('sum(amount) as balance')->groupBy('user_id')->pluck('balance', 'user_id')
                : collect(),
            'canRedeem' => $this->user()->isStudent() && $this->classroom->isActive() && $this->classroom->shop_open,
            'balance' => $canManage ? null : $entries->sum('amount'),
            'entries' => $canManage ? collect() : $entries->latest('id')->limit(15)->get(),
            'students' => $canManage && $this->classroom->isActive() ? User::query()
                ->where('role', UserRole::Student)
                ->whereHas('enrollments', fn ($query) => $query->where('classroom_id', $classroomId)->where('status', EnrollmentStatus::Active))
                ->orderBy('name')->orderBy('id')->get(['id', 'name']) : collect(),
            'catalog' => DB::table('classroom_rewards')->where('classroom_id', $classroomId)
                ->when(! $canManage, fn ($query) => $query->where('enabled', true))
                ->latest('id')->paginate(12, pageName: 'brindes'),
            'redemptions' => DB::table('reward_redemptions as redemptions')
                ->join('classroom_rewards as rewards', 'rewards.id', '=', 'redemptions.classroom_reward_id')
                ->leftJoin('users', 'users.id', '=', 'redemptions.user_id')
                ->where('rewards.classroom_id', $classroomId)
                ->when(! $canManage, fn ($query) => $query->where('redemptions.user_id', $this->user()->id))
                ->orderByRaw("case when redemptions.status = 'pending' then 0 else 1 end")
                ->orderByDesc('redemptions.id')
                ->paginate(15, ['redemptions.*', 'rewards.title', 'users.name'], 'resgates'),
        ]);
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
