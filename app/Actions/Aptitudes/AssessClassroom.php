<?php

namespace App\Actions\Aptitudes;

use App\Models\Classroom;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class AssessClassroom
{
    public function __construct(private SaveAssessment $saveAssessment) {}

    /**
     * Record the same moment for several students at once. All of them are saved, or none.
     *
     * @param  array{title: string, assessed_on: string}  $attributes
     * @param  array<int, array{levels: array<int, int>, comment: ?string}>  $students  What the teacher saw, keyed by student id.
     *
     * @throws ValidationException
     */
    public function handle(User $teacher, Classroom $classroom, array $attributes, array $students): void
    {
        Gate::forUser($teacher)->authorize('manageTrail', $classroom);

        if ($students === []) {
            throw ValidationException::withMessages(['levels' => 'Marque o nível de pelo menos um aluno.']);
        }

        DB::transaction(function () use ($teacher, $classroom, $attributes, $students) {
            foreach ($students as $studentId => $seen) {
                $this->saveAssessment->handle($teacher, $classroom, $studentId, null, [
                    ...$attributes,
                    'comment' => $seen['comment'],
                    'next_step' => null,
                ], $seen['levels']);
            }
        });
    }
}
