<?php

namespace App\Livewire\Account;

use App\Models\User;
use App\Support\StudentPoints;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * "Meus SenaCoins": the balance of a student in each class and how the points came.
 */
#[Title('Meus SenaCoins')]
class Points extends Component
{
    private const HISTORY = 8;

    public function mount(): void
    {
        abort_unless($this->user()->isStudent(), 403);
    }

    public function render(): View
    {
        $user = $this->user();
        abort_unless($user->isStudent(), 403);

        $balances = StudentPoints::balances($user);

        return view('livewire.account.points', [
            'balances' => $balances,
            'total' => $balances->filter(fn (array $row): bool => $row['classroom']->isActive())->sum('balance'),
            'recent' => $balances->sum('recent'),
            'history' => $balances->mapWithKeys(fn (array $row): array => [
                $row['classroom']->id => DB::table('classroom_point_entries')
                    ->where('classroom_id', $row['classroom']->id)->where('user_id', $user->id)
                    ->latest('id')->limit(self::HISTORY)->get(['id', 'amount', 'reason', 'created_at']),
            ]),
        ]);
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
