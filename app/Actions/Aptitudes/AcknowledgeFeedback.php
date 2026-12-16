<?php

namespace App\Actions\Aptitudes;

use App\Actions\RecordAuditLog;
use App\Models\Assessment;
use App\Models\Classroom;
use App\Models\FinalReview;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class AcknowledgeFeedback
{
    public function __construct(private RecordAuditLog $recordAuditLog) {}

    /**
     * The student confirms that they read what the teacher wrote. It says "I read it", not "I agree".
     *
     * A closed class accepts it too, because the final review usually arrives after the last lesson.
     *
     * @param  string  $version  The version() of the text on the screen of the student: the teacher may have changed it since.
     *
     * @throws ValidationException
     */
    public function handle(User $student, Assessment|FinalReview $feedback, string $version): void
    {
        Gate::forUser($student)->authorize('viewTrail', [$feedback->classroom, $student->id]);

        abort_unless($feedback->user_id === $student->id, 404);

        DB::transaction(function () use ($student, $feedback, $version) {
            $classroom = Classroom::query()->lockForUpdate()->findOrFail($feedback->classroom_id);

            if ($feedback->refresh()->version() !== $version) {
                throw ValidationException::withMessages([
                    $feedback instanceof Assessment ? "assessment.{$feedback->id}" : 'review' => 'O professor mudou este texto depois que você abriu a página. Leia de novo e confirme.',
                ]);
            }

            if ($feedback->acknowledged_at !== null) {
                return;
            }

            $feedback->acknowledged_at = now();
            $feedback->save();

            $this->recordAuditLog->handle($student, 'trail.acknowledged', $classroom, [
                'title' => $feedback instanceof Assessment ? $feedback->title : 'Relatório final',
            ]);
        });
    }
}
