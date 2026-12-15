<?php

namespace App\Support;

use App\Models\Classroom;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * How much the students take part in their classrooms, for the administrator.
 *
 * Taking part means doing what the teacher published as an activity, such as quizzes, forms, reflections and
 * polls, counted the same way as the Progresso tab of the classroom.
 */
final class ParticipationReport
{
    /** A student who has not used the system for this many days counts as away. */
    public const AWAY_DAYS = 7;

    /**
     * One row per student and classroom, and one summary per classroom.
     *
     * @param  Collection<int, Classroom>  $classrooms
     * @return array{
     *     students: Collection<int, array{student: User, classroom: Classroom, done: int, total: int, rate: ?int, coins: int}>,
     *     classrooms: Collection<int, array{classroom: Classroom, students: int, activities: int, rate: ?int, away: int}>
     * }
     */
    public static function for(Collection $classrooms): array
    {
        $students = collect();
        $summaries = collect();
        $awaySince = now()->subDays(self::AWAY_DAYS);

        foreach ($classrooms as $classroom) {
            $totals = ClassroomProgress::totals($classroom);
            $total = array_sum($totals);

            $learners = ClassroomProgress::students($classroom)->select(['users.id', 'users.name', 'users.last_seen_at'])->orderBy('users.name');
            ClassroomProgress::addCounts($learners, $classroom);
            $learners = $learners->get();
            $coins = self::coinsEarned($classroom, $learners->modelKeys());

            $rows = $learners->map(function (User $student) use ($classroom, $totals, $total, $coins): array {
                $done = min($total, collect($totals)->keys()->sum(fn (string $kind): int => (int) $student->{"{$kind}_count"}));

                return [
                    'student' => $student,
                    'classroom' => $classroom,
                    'done' => $done,
                    'total' => $total,
                    'rate' => $total > 0 ? (int) round($done * 100 / $total) : null,
                    'coins' => $coins[$student->id] ?? 0,
                ];
            });

            $rated = $rows->whereNotNull('rate');
            $summaries->push([
                'classroom' => $classroom,
                'students' => $rows->count(),
                'activities' => $total,
                'rate' => $rated->isEmpty() ? null : (int) round($rated->avg('rate')),
                'away' => $rows->filter(fn (array $row): bool => self::isAway($row['student']->last_seen_at, $awaySince))->count(),
            ]);
            $students = $students->concat($rows);
        }

        return ['students' => $students, 'classrooms' => $summaries];
    }

    /**
     * From the student who takes part the most to the one who takes part the least. Ties go to whoever
     * did more activities, then to whoever earned more SenaCoins. Classrooms without activities have
     * nothing to compare, so their students stay out.
     *
     * @param  Collection<int, array{student: User, done: int, rate: ?int, coins: int}>  $rows
     * @return Collection<int, array{student: User, done: int, rate: ?int, coins: int}>
     */
    public static function ranking(Collection $rows): Collection
    {
        return $rows->whereNotNull('rate')->sortBy([
            ['rate', 'desc'],
            ['done', 'desc'],
            ['coins', 'desc'],
            ['student.name', 'asc'],
        ])->values();
    }

    public static function isAway(?CarbonInterface $lastSeenAt, CarbonInterface $awaySince): bool
    {
        return $lastSeenAt === null || $lastSeenAt->lt($awaySince);
    }

    /**
     * SenaCoins each student earned in the classroom. Prizes taken from the shop do not lower it.
     *
     * @param  list<int>  $userIds
     * @return array<int, int>
     */
    private static function coinsEarned(Classroom $classroom, array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        return DB::table('classroom_point_entries')
            ->where('classroom_id', $classroom->id)->whereIn('user_id', $userIds)->where('amount', '>', 0)
            ->groupBy('user_id')->selectRaw('user_id, sum(amount) as earned')
            ->pluck('earned', 'user_id')->map(fn ($earned): int => (int) $earned)->all();
    }
}
