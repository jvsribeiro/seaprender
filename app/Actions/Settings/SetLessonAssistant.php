<?php

namespace App\Actions\Settings;

use App\Actions\RecordAuditLog;
use App\Models\Setting;
use App\Models\User;
use App\Support\Ai\AssistantAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * The administration decides if the teachers of the site can use the AI. Turned off, it disappears for all of them;
 * turned on again, each teacher gets back the choice they had made.
 */
class SetLessonAssistant
{
    public function __construct(private RecordAuditLog $recordAuditLog, private AssistantAccess $access) {}

    public function handle(User $actor, bool $enabled): void
    {
        Gate::forUser($actor)->authorize('administer');

        DB::transaction(function () use ($actor, $enabled): void {
            if ($this->access->isOnForSite() === $enabled) {
                return;
            }

            Setting::query()->updateOrCreate(['key' => AssistantAccess::SETTING], ['value' => $enabled]);

            $this->recordAuditLog->handle($actor, $enabled ? 'settings.assistant_on' : 'settings.assistant_off');
        });
    }
}
