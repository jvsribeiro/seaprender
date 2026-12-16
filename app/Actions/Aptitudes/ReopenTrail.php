<?php

namespace App\Actions\Aptitudes;

use App\Actions\RecordAuditLog;
use App\Models\FinalReview;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ReopenTrail
{
    public function __construct(private RecordAuditLog $recordAuditLog) {}

    /**
     * Drop the final review of a student, so the teacher can assess again. The assessments stay as they are.
     */
    public function handle(User $teacher, FinalReview $review): void
    {
        Gate::forUser($teacher)->authorize('manageTrail', $review->classroom);

        DB::transaction(function () use ($teacher, $review) {
            $this->recordAuditLog->handle($teacher, 'trail.reopened', $review->classroom, ['student' => $review->student->name]);

            $review->delete();
        });
    }
}
