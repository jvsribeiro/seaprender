<?php

namespace App\Actions\Forms;

use App\Actions\RecordAuditLog;
use App\Models\Form;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class RemoveForm
{
    public function __construct(private RecordAuditLog $recordAuditLog) {}

    /**
     * Delete the form. Its answers and its post on the feed go with it.
     */
    public function handle(User $actor, Form $form): void
    {
        Gate::forUser($actor)->authorize('manage', $form->classroom);

        DB::transaction(function () use ($actor, $form) {
            $form = Form::query()->lockForUpdate()->find($form->id);

            if ($form === null) {
                return;
            }

            $this->recordAuditLog->handle($actor, 'form.removed', $form, ['title' => $form->title]);

            $form->delete();
        });
    }
}
