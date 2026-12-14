<?php

namespace App\Actions\Classrooms;

use App\Actions\RecordAuditLog;
use App\Enums\ClassroomStatus;
use App\Models\Classroom;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ChangeClassroomStatus
{
    public function __construct(private RecordAuditLog $recordAuditLog) {}

    /**
     * Close or reopen a class. Its teacher and the administrator can do it.
     */
    public function handle(User $actor, Classroom $classroom, ClassroomStatus $status): void
    {
        Gate::forUser($actor)->authorize('oversee', $classroom);

        DB::transaction(function () use ($actor, $classroom, $status) {
            $classroom->status = $status;
            $classroom->save();

            $this->recordAuditLog->handle($actor, 'classroom.status_changed', $classroom, ['status' => $status->value]);
        });
    }
}
