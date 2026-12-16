<?php

namespace App\Support;

use App\Enums\AptitudeLevel;
use App\Models\Aptitude;
use App\Models\Assessment;
use App\Models\Classroom;
use App\Models\FinalReview;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reads the assessments of a class. Nothing here is an average: the levels are steps in an order, so the numbers
 * shown are counts. What the student did in the class (activities, SenaCoins) never changes a level.
 */
final class AptitudeTrail
{
    /**
     * A student without an assessment for this long is due for one.
     */
    public const STALE_DAYS = 30;

    /**
     * The trail of one student, from the first assessment to the final review.
     *
     * Each aptitude carries its number on the map, the level of the first and of the latest time it was seen and the
     * level of every assessment, keyed by assessment id. The steps say, for each assessment, what was seen and the level
     * it had before. Participation is there to give context and stays apart: taking part is not an aptitude.
     *
     * @return array{
     *     assessments: EloquentCollection<int, Assessment>,
     *     steps: array<int, list<array{name: string, level: AptitudeLevel, previous: ?AptitudeLevel}>>,
     *     aptitudes: Collection<int, array{id: int, number: int, name: string, description: ?string, first: ?AptitudeLevel, latest: ?AptitudeLevel, levels: array<int, AptitudeLevel>}>,
     *     review: ?FinalReview,
     *     summary: array{aptitudes: int, seen: int, reached: int, improved: int},
     *     participation: array{done: int, total: int}
     * }
     */
    public static function forStudent(Classroom $classroom, int $studentId): array
    {
        $assessments = $classroom->assessments()->where('user_id', $studentId)
            ->with(['aptitudes', 'author:id,name'])->orderBy('assessed_on')->orderBy('id')->get();
        $review = $classroom->finalReviews()->where('user_id', $studentId)->with('author:id,name')->first();

        $levels = [];
        $steps = [];

        foreach ($assessments as $assessment) {
            $seen = $assessment->levels();

            foreach ($assessment->aptitudes as $aptitude) {
                $earlier = $levels[$aptitude->id] ?? [];
                $steps[$assessment->id][] = [
                    'name' => $aptitude->name,
                    'level' => $seen[$aptitude->id],
                    'previous' => $earlier === [] ? null : end($earlier),
                ];
                $levels[$aptitude->id][$assessment->id] = $seen[$aptitude->id];
            }
        }

        $aptitudes = self::aptitudes($classroom, array_keys($levels), $review)
            ->values()
            ->map(function (Aptitude $aptitude, int $index) use ($levels): array {
                $seen = array_values($levels[$aptitude->id] ?? []);

                return [
                    'id' => $aptitude->id,
                    'number' => $index + 1,
                    'name' => $aptitude->name,
                    'description' => $aptitude->description,
                    'first' => $seen[0] ?? null,
                    'latest' => $seen[count($seen) - 1] ?? null,
                    'levels' => $levels[$aptitude->id] ?? [],
                ];
            });

        return [
            'assessments' => $assessments,
            'steps' => $steps,
            'aptitudes' => $aptitudes,
            'review' => $review,
            'summary' => [
                'aptitudes' => $aptitudes->count(),
                'seen' => $aptitudes->whereNotNull('latest')->count(),
                'reached' => $aptitudes->filter(fn (array $row): bool => $row['latest']?->isReached() ?? false)->count(),
                'improved' => $aptitudes->filter(fn (array $row): bool => $row['latest']?->value > $row['first']?->value)->count(),
            ],
            'participation' => self::participation($classroom, $studentId, $review),
        ];
    }

    /**
     * The latest level of each student in each aptitude, keyed by student id and then by aptitude id.
     *
     * @param  list<int>  $studentIds
     * @return array<int, array<int, AptitudeLevel>>
     */
    public static function latestLevels(Classroom $classroom, array $studentIds): array
    {
        $latest = [];

        $ratings = DB::table('aptitude_assessment as ratings')
            ->join('assessments', 'assessments.id', '=', 'ratings.assessment_id')
            ->where('assessments.classroom_id', $classroom->id)->whereIn('assessments.user_id', $studentIds)
            ->orderBy('assessments.assessed_on')->orderBy('assessments.id')
            ->get(['assessments.user_id', 'ratings.aptitude_id', 'ratings.level']);

        foreach ($ratings as $rating) {
            $latest[(int) $rating->user_id][(int) $rating->aptitude_id] = AptitudeLevel::from((int) $rating->level);
        }

        return $latest;
    }

    /**
     * The day of the latest assessment of each student.
     *
     * @param  list<int>  $studentIds
     * @return array<int, CarbonInterface>
     */
    public static function latestDates(Classroom $classroom, array $studentIds): array
    {
        return DB::table('assessments')->where('classroom_id', $classroom->id)->whereIn('user_id', $studentIds)
            ->groupBy('user_id')->selectRaw('user_id, max(assessed_on) as assessed_on')
            ->pluck('assessed_on', 'user_id')->map(fn (string $day): CarbonInterface => Carbon::parse($day))->all();
    }

    /**
     * Students of the class with assessments and no final review yet.
     */
    public static function waitingForReview(Classroom $classroom): int
    {
        return ClassroomProgress::students($classroom)
            ->whereIn('users.id', $classroom->assessments()->select('user_id'))
            ->whereNotIn('users.id', $classroom->finalReviews()->select('user_id'))
            ->count();
    }

    /**
     * Activities done in the class. The final review keeps the numbers of the day it was delivered.
     *
     * @return array{done: int, total: int}
     */
    private static function participation(Classroom $classroom, int $studentId, ?FinalReview $review): array
    {
        if ($review) {
            return ['done' => $review->activities_done, 'total' => $review->activities_total];
        }

        $checklist = ClassroomProgress::checklist($classroom, $studentId);

        return ['done' => $checklist['done']->count(), 'total' => $checklist['total']];
    }

    /**
     * The aptitudes of a trail: those in use and those the student was assessed in, even if archived since.
     * A delivered report keeps the list and the order it had on that day.
     *
     * @param  list<int>  $seenIds
     * @return EloquentCollection<int, Aptitude>
     */
    private static function aptitudes(Classroom $classroom, array $seenIds, ?FinalReview $review): EloquentCollection
    {
        $aptitudes = $classroom->aptitudes()->orderBy('position')->orderBy('id')->get();

        if ($review) {
            return $aptitudes->only($review->aptitude_ids)
                ->sortBy(fn (Aptitude $aptitude): int => (int) array_search($aptitude->id, $review->aptitude_ids, true));
        }

        return $aptitudes->filter(fn (Aptitude $aptitude): bool => $aptitude->archived_at === null || in_array($aptitude->id, $seenIds, true));
    }
}
