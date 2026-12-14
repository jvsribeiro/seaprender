<?php

namespace App\Actions\Forms;

use App\Actions\Posts\PublishPost;
use App\Actions\RecordAuditLog;
use App\Enums\FormStatus;
use App\Enums\PostType;
use App\Models\Classroom;
use App\Models\Form;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PublishForm
{
    public function __construct(
        private PublishPost $publishPost,
        private RecordAuditLog $recordAuditLog,
    ) {}

    /**
     * Open the form to the students and announce it on the classroom feed, exactly once.
     *
     * @throws ValidationException
     */
    public function handle(User $actor, Form $form): void
    {
        Gate::forUser($actor)->authorize('manage', $form->classroom);

        DB::transaction(function () use ($actor, $form) {
            $form = Form::query()->lockForUpdate()->findOrFail($form->id);
            $classroom = Classroom::query()->findOrFail($form->classroom_id);

            if (! $form->isDraft()) {
                return;
            }

            if (! $classroom->isActive()) {
                throw ValidationException::withMessages(['title' => 'Reative a turma para publicar.']);
            }

            if (! $form->questions) {
                throw ValidationException::withMessages(['title' => 'Adicione pelo menos uma pergunta antes de publicar.']);
            }

            $form->status = FormStatus::Published;
            $form->published_at = now();
            $form->save();

            $this->publishPost->handle($actor, $classroom, [
                'type' => PostType::Form,
                'title' => $form->title,
                'body' => $form->description,
                'form_id' => $form->id,
            ]);

            $this->recordAuditLog->handle($actor, 'form.published', $form, ['title' => $form->title]);
        });
    }
}
