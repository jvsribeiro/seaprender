<?php

namespace App\Actions\Aptitudes;

use App\Actions\RecordAuditLog;
use App\Models\Classroom;
use App\Models\FinalReview;
use App\Models\User;
use App\Notifications\ClassroomNotice;
use App\Support\AptitudeTrail;
use App\Support\ClassroomProgress;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SaveFinalReview
{
    public function __construct(private RecordAuditLog $recordAuditLog) {}

    /**
     * Close the trail of a student with the opinion of the teacher, or correct that opinion.
     *
     * Unlike an assessment, this also works in a closed class: the end of the class is when the report is written.
     *
     * @throws ValidationException
     */
    public function handle(User $teacher, Classroom $classroom, int $studentId, string $opinion, ?string $nextStep): FinalReview
    {
        Gate::forUser($teacher)->authorize('manageTrail', $classroom);

        return DB::transaction(function () use ($teacher, $classroom, $studentId, $opinion, $nextStep) {
            $classroom = Classroom::query()->lockForUpdate()->findOrFail($classroom->id);
            $student = ClassroomProgress::students($classroom)->findOrFail($studentId);

            if ($classroom->assessments()->where('user_id', $student->id)->doesntExist()) {
                throw ValidationException::withMessages(['opinion' => 'Avalie o aluno pelo menos uma vez antes do relatório final.']);
            }

            $review = $classroom->finalReviews()->where('user_id', $student->id)->first();
            $isNew = $review === null;

            if ($isNew) {
                $trail = AptitudeTrail::forStudent($classroom, $student->id);
                $review = $classroom->finalReviews()->make([
                    'author_id' => $teacher->id,
                    'aptitude_ids' => $trail['aptitudes']->pluck('id')->all(),
                    'activities_done' => $trail['participation']['done'],
                    'activities_total' => $trail['participation']['total'],
                ]);
                $review->user_id = $student->id;
            }

            $review->fill(['opinion' => $opinion, 'next_step' => $nextStep ?: null]);

            // Whoever read the earlier text has not read this one.
            if ($review->isDirty()) {
                $review->acknowledged_at = null;
            }

            $review->save();

            $this->recordAuditLog->handle($teacher, $isNew ? 'trail.finished' : 'trail.final_updated', $classroom, ['student' => $student->name]);

            if ($isNew) {
                $student->notify(ClassroomNotice::finalReviewDelivered($review));
            }

            return $review;
        });
    }
}
