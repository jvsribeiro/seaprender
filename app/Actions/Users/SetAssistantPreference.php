<?php

namespace App\Actions\Users;

use App\Actions\RecordAuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * A teacher turns the AI on or off for themselves. The other teachers are not affected.
 */
class SetAssistantPreference
{
    public function __construct(private RecordAuditLog $recordAuditLog) {}

    public function handle(User $teacher, bool $enabled): void
    {
        abort_unless($teacher->isTeacher(), 403);

        DB::transaction(function () use ($teacher, $enabled): void {
            if ($teacher->ai_enabled === $enabled) {
                return;
            }

            $teacher->ai_enabled = $enabled;
            $teacher->save();

            $this->recordAuditLog->handle($teacher, $enabled ? 'user.assistant_on' : 'user.assistant_off', $teacher);
        });
    }
}
