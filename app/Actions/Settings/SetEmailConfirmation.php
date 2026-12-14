<?php

namespace App\Actions\Settings;

use App\Actions\RecordAuditLog;
use App\Models\Setting;
use App\Models\User;
use App\Support\EmailConfirmation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * The administration decides if a new account confirms the e-mail before entering. Turned off, new accounts enter
 * right away and nobody waits for the link; turned on again, whoever never confirmed is asked for it.
 */
class SetEmailConfirmation
{
    public function __construct(private RecordAuditLog $recordAuditLog) {}

    public function handle(User $actor, bool $required): void
    {
        Gate::forUser($actor)->authorize('administer');

        DB::transaction(function () use ($actor, $required): void {
            if (EmailConfirmation::required() === $required) {
                return;
            }

            Setting::query()->updateOrCreate(['key' => EmailConfirmation::SETTING], ['value' => $required]);

            $this->recordAuditLog->handle($actor, $required ? 'settings.email_confirmation_on' : 'settings.email_confirmation_off');
        });
    }
}
