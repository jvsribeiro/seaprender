<?php

namespace App\Actions\Aptitudes;

use App\Actions\RecordAuditLog;
use App\Models\Assessment;
use App\Models\Classroom;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class RemoveAssessment
{
    public function __construct(private RecordAuditLog $recordAuditLog) {}

    /**
     * Take a stop off the trail of a student, with its levels and its comment.
     *
     * @throws ValidationException
     */
    public function handle(User $teacher, Assessment $assessment): void
    {
        Gate::forUser($teacher)->authorize('manageTrail', $assessment->classroom);

        DB::transaction(function () use ($teacher, $assessment) {
            $classroom = Classroom::query()->lockForUpdate()->findOrFail($assessment->classroom_id);

            if (! $classroom->isActive()) {
                throw ValidationException::withMessages(["assessment.{$assessment->id}" => 'Reative a turma para apagar avaliações.']);
            }

            if ($classroom->finalReviews()->where('user_id', $assessment->user_id)->exists()) {
                throw ValidationException::withMessages(["assessment.{$assessment->id}" => 'O relatório final já foi entregue. Reabra a trilha para mudar as avaliações.']);
            }

            $this->recordAuditLog->handle($teacher, 'trail.assessment_removed', $classroom, [
                'title' => $assessment->title,
                'student' => $assessment->student->name,
            ]);

            $assessment->delete();
        });
    }
}
