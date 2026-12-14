<?php

namespace App\Livewire\Classrooms;

use App\Actions\Classrooms\ManageRewards;
use App\Enums\PointRule;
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
use Livewire\WithPagination;

class Shop extends Component
{
    use WithPagination;

    #[Locked]
    public Classroom $classroom;

    #[Locked]
    public string $operationId;

    public string $rewardTitle = '';

    public string $description = '';

    public string $cost = '';

    public string $stock = '';

    /** @var array<string, int|string> Points of each automatic rule, keyed by PointRule value. */
    public array $rules = [];

    public function mount(Classroom $classroom): void
    {
        Gate::authorize('view', $classroom);

        $this->classroom = $classroom;
        $this->operationId = (string) Str::uuid();
        $this->rules = $classroom->pointRules();
    }

    /**
     * Points the teacher gives while the shop is open show up in the balance without reloading.
     */
    #[On('points-arrived')]
    public function refreshBalance(): void {}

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
            ['rules.*' => 'SenaCoins'],
        );

        $rewards->saveRules($this->user(), $this->classroom, $data['rules']);

        $this->rules = $this->classroom->refresh()->pointRules();
        $this->dispatch('toast', message: 'SenaCoins padrão salvos.');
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
        $this->dispatch('points-changed');
        $this->dispatch('sfx', sound: 'coin');
        $this->dispatch('toast', message: 'Resgate solicitado. O professor recebe um aviso para entregar.');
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
            'canRedeem' => $this->user()->isStudent() && $this->classroom->isActive() && $this->classroom->shop_open,
            'balance' => $canManage ? null : $entries->sum('amount'),
            'entries' => $canManage ? collect() : $entries->latest('id')->limit(15)->get(),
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
