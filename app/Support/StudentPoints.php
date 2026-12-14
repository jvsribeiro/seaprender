<?php

namespace App\Support;

use App\Models\Classroom;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Shop points of a student across the classes they are enrolled in.
 */
class StudentPoints
{
    public const RECENT_DAYS = 7;

    /**
     * Balance of each class, the classes still running first.
     *
     * @return Collection<int, array{classroom: Classroom, balance: int, recent: int}> Recent counts the points earned in the last days.
     */
    public static function balances(User $student): Collection
    {
        $classrooms = $student->enrolledClassrooms()->orderBy('name')->get();

        $sums = DB::table('classroom_point_entries')
            ->where('user_id', $student->id)
            ->whereIn('classroom_id', $classrooms->modelKeys())
            ->groupBy('classroom_id')
            ->select('classroom_id')
            ->selectRaw('sum(amount) as balance')
            ->selectRaw('sum(case when amount > 0 and created_at >= ? then amount else 0 end) as recent', [now()->subDays(self::RECENT_DAYS)])
            ->get()
            ->keyBy('classroom_id');

        return $classrooms
            ->map(fn (Classroom $classroom): array => [
                'classroom' => $classroom,
                'balance' => (int) ($sums->get($classroom->id)->balance ?? 0),
                'recent' => (int) ($sums->get($classroom->id)->recent ?? 0),
            ])
            ->sortBy(fn (array $row): int => $row['classroom']->isActive() ? 0 : 1)
            ->values();
    }
}
