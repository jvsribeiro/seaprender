<?php

namespace App\Actions\Classrooms;

use App\Actions\RecordAuditLog;
use App\Models\Classroom;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Turns the Dev Ranking of a class on or off. It starts off: each teacher decides if a ranking helps the class.
 */
class SetClassroomRanking
{
    public function __construct(private RecordAuditLog $recordAuditLog) {}

    public function handle(User $actor, Classroom $classroom, bool $enabled): void
    {
        Gate::forUser($actor)->authorize('manage', $classroom);

        DB::transaction(function () use ($actor, $classroom, $enabled): void {
            $locked = Classroom::query()->lockForUpdate()->findOrFail($classroom->id);
            if ($locked->ranking_enabled === $enabled) {
                return;
            }

            $locked->ranking_enabled = $enabled;
            $locked->save();

            $this->recordAuditLog->handle($actor, $enabled ? 'classroom.ranking_on' : 'classroom.ranking_off', $locked);
        });

        $classroom->ranking_enabled = $enabled;
    }
}
