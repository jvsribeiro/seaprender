<?php

namespace App\Actions\Forms;

use App\Actions\RecordAuditLog;
use App\Enums\FormStatus;
use App\Models\Form;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CloseForm
{
    public function __construct(private RecordAuditLog $recordAuditLog) {}

    /**
     * Stop receiving answers. The answers already sent stay available to the teacher and to each student.
     */
    public function handle(User $actor, Form $form): void
    {
        Gate::forUser($actor)->authorize('manage', $form->classroom);

        DB::transaction(function () use ($actor, $form) {
            $form = Form::query()->lockForUpdate()->findOrFail($form->id);

            if (! $form->isPublished()) {
                return;
            }

            $form->status = FormStatus::Closed;
            $form->closed_at = now();
            $form->save();

            $this->recordAuditLog->handle($actor, 'form.closed', $form, ['title' => $form->title]);
        });
    }
}
