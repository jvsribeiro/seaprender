<?php

namespace App\Actions\Classrooms;

use App\Enums\PointRule;
use App\Models\Classroom;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

class AwardAutomaticPoints
{
    /**
     * Credit the points of a classroom rule to a student, once per reference.
     *
     * The operation id is derived from the rule, the reference and the student, so calling this
     * again for the same participation never credits twice. A rule set to zero grants nothing.
     *
     * @param  string  $reference  What earned the points, such as "quiz:12" or "live:7".
     */
    public function handle(Classroom $classroom, int $studentId, PointRule $rule, string $reference, ?string $detail = null): bool
    {
        $points = $classroom->pointsFor($rule);

        if ($points < 1) {
            return false;
        }

        return DB::table('classroom_point_entries')->insertOrIgnore([
            'classroom_id' => $classroom->id,
            'user_id' => $studentId,
            'actor_id' => null,
            'operation_id' => Uuid::uuid5(Uuid::NAMESPACE_URL, "se-aprender:auto:{$classroom->id}:{$rule->value}:{$reference}:{$studentId}")->toString(),
            'amount' => $points,
            'reason' => Str::limit($detail ? $rule->label().' · '.$detail : $rule->label(), 157),
            'created_at' => now(),
        ]) > 0;
    }
}
