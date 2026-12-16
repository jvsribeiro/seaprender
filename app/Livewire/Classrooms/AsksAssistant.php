<?php

namespace App\Livewire\Classrooms;

use App\Actions\RecordAuditLog;
use App\Models\User;
use App\Support\Ai\AssistantAccess;
use App\Support\Ai\AssistantException;
use App\Support\Ai\AssistantQuota;
use App\Support\Ai\LessonMaterial;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\On;

/**
 * Lets a component of a classroom ask the AI for drafts. The component keeps the classroom in $classroom.
 */
trait AsksAssistant
{
    /**
     * The teacher turned the AI on or off in the account menu, so its buttons come or go at once.
     */
    #[On('assistant-changed')]
    public function refreshAssistant(): void {}

    private function authorizeAssistant(): void
    {
        Gate::authorize('manage', $this->classroom);

        abort_unless(app(AssistantAccess::class)->allows(Auth::user()), 404);
    }

    /**
     * Ask for a draft within the hourly limit of the teacher. When the assistant fails, its message goes to the field.
     *
     * @template TDraft
     *
     * @param  Closure(): TDraft  $write
     * @return TDraft|null
     */
    private function askAssistant(Closure $write, string $field, string $kind): mixed
    {
        /** @var User $teacher */
        $teacher = Auth::user();

        try {
            AssistantQuota::spend($teacher);
            set_time_limit(150);

            $draft = $write();
        } catch (AssistantException $exception) {
            $this->addError($field, $exception->getMessage());

            return null;
        }

        app(RecordAuditLog::class)->handle($teacher, 'classroom.ai_used', $this->classroom, ['kind' => $kind]);

        return $draft;
    }

    /**
     * @return list<string>
     */
    private static function lessonFileRules(): array
    {
        return ['file', 'extensions:'.implode(',', LessonMaterial::EXTENSIONS), 'max:'.LessonMaterial::MAX_KILOBYTES];
    }
}
