<?php

namespace App\Support;

use App\Models\Classroom;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The Dev Ranking of a class: its students ordered by the SenaCoins they earned there.
 * Spending in the shop does not move anyone down, and equal totals share the position.
 */
final class ClassroomRanking
{
    /** How many places the students see. The teacher sees the whole class. */
    public const TOP = 10;

    /**
     * @return Collection<int, array{position: int, user: User, earned: int}>
     */
    public static function for(Classroom $classroom): Collection
    {
        $earned = DB::table('classroom_point_entries')
            ->where('classroom_id', $classroom->id)
            ->whereNull('reward_redemption_id')
            ->groupBy('user_id')
            ->selectRaw('user_id, SUM(amount) as earned')
            ->pluck('earned', 'user_id');

        $students = $classroom->activeEnrollments()
            ->with('user:id,name,role')
            ->get()
            ->pluck('user')
            ->filter(fn (?User $user): bool => $user?->isStudent() ?? false)
            ->map(fn (User $student): array => ['user' => $student, 'earned' => (int) ($earned[$student->id] ?? 0)])
            ->sortBy([['earned', 'desc'], ['user.name', 'asc']])
            ->values();

        $ranking = collect();
        foreach ($students as $index => $row) {
            $previous = $ranking->last();
            $ranking->push([
                'position' => $previous !== null && $previous['earned'] === $row['earned'] ? $previous['position'] : $index + 1,
                ...$row,
            ]);
        }

        return $ranking;
    }
}
