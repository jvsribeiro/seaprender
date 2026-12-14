<?php

namespace App\Actions\Classrooms;

use App\Enums\PointRule;
use App\Models\Classroom;
use App\Models\User;
use App\Notifications\ClassroomNotice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

class AwardAutomaticPoints
{
    /**
     * Credit the points of a classroom rule to a student, once per reference.
     *
     * @param  string  $reference  What earned the points, such as "quiz:12" or "live:7".
     */
    public function handle(Classroom $classroom, int $studentId, PointRule $rule, string $reference, ?string $detail = null): bool
    {
        return $this->grant($classroom, $studentId, $classroom->pointsFor($rule), self::key($rule, $reference), $detail ? $rule->label().' · '.$detail : $rule->label()) > 0;
    }

    /**
     * Credit points to a student once per key and tell the student in the bell.
     *
     * The operation id is derived from the classroom, the key and the student, so calling this again
     * for the same participation never credits twice. Zero points grant nothing.
     *
     * @return int The points credited now: zero when the student had already received them.
     */
    public function grant(Classroom $classroom, int $studentId, int $points, string $key, string $reason, bool $notify = true): int
    {
        if ($points < 1) {
            return 0;
        }

        $credited = DB::table('classroom_point_entries')->insertOrIgnore([
            'classroom_id' => $classroom->id,
            'user_id' => $studentId,
            'actor_id' => null,
            'operation_id' => self::operationId($classroom, $key, $studentId),
            'amount' => $points,
            'reason' => Str::limit($reason, 157),
            'created_at' => now(),
        ]) > 0;

        if ($credited && $notify) {
            User::query()->find($studentId)?->notify(ClassroomNotice::pointsEarned($classroom, $points, $reason));
        }

        return $credited ? $points : 0;
    }

    /**
     * Points each of the given students already received for a key. Students not paid yet are left out.
     *
     * @param  iterable<int>  $studentIds
     * @return array<int, int>
     */
    public function receivedBy(Classroom $classroom, string $key, iterable $studentIds): array
    {
        $students = [];
        foreach ($studentIds as $studentId) {
            $students[self::operationId($classroom, $key, (int) $studentId)] = (int) $studentId;
        }

        if ($students === []) {
            return [];
        }

        return DB::table('classroom_point_entries')->whereIn('operation_id', array_keys($students))->pluck('amount', 'operation_id')
            ->mapWithKeys(fn (int|string $amount, string $operationId): array => [$students[$operationId] => (int) $amount])->all();
    }

    /**
     * Points one student already received for each of the given keys. Keys not paid yet are left out.
     *
     * @param  list<string>  $keys
     * @return array<string, int>
     */
    public function receivedFor(Classroom $classroom, int $studentId, array $keys): array
    {
        $operations = [];
        foreach ($keys as $key) {
            $operations[self::operationId($classroom, $key, $studentId)] = $key;
        }

        if ($operations === []) {
            return [];
        }

        return DB::table('classroom_point_entries')->whereIn('operation_id', array_keys($operations))->pluck('amount', 'operation_id')
            ->mapWithKeys(fn (int|string $amount, string $operationId): array => [$operations[$operationId] => (int) $amount])->all();
    }

    public static function key(PointRule $rule, string $reference): string
    {
        return "{$rule->value}:{$reference}";
    }

    private static function operationId(Classroom $classroom, string $key, int $studentId): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, "se-aprender:auto:{$classroom->id}:{$key}:{$studentId}")->toString();
    }
}
