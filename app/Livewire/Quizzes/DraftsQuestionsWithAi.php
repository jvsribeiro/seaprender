<?php

namespace App\Livewire\Quizzes;

use App\Actions\RecordAuditLog;
use App\Contracts\LessonAssistant;
use App\Models\Classroom;
use App\Models\User;
use App\Support\Ai\AssistantAccess;
use App\Support\Ai\AssistantException;
use App\Support\Ai\AssistantQuota;
use App\Support\Ai\LessonMaterial;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\On;

/**
 * Adds AI drafting to an editor that uses EditsQuestions and WithFileUploads.
 * Generated questions only fill the editor: nothing is saved or published until the teacher does it.
 */
trait DraftsQuestionsWithAi
{
    public string $aiPrompt = '';

    public string $aiCount = '5';

    /** @var UploadedFile|null */
    public $aiFile = null;

    abstract protected function assistantClassroom(): Classroom;

    /**
     * The teacher turned the AI on or off in the account menu, so its buttons come or go at once.
     */
    #[On('assistant-changed')]
    public function refreshAssistant(): void {}

    public function generateWithAi(LessonAssistant $assistant, AssistantAccess $access): void
    {
        Gate::authorize('manage', $this->assistantClassroom());

        abort_unless($access->allows(Auth::user()), 404);

        $data = $this->validate([
            'aiPrompt' => ['nullable', 'required_without:aiFile', 'string', 'max:1000'],
            'aiCount' => ['required', 'integer', 'between:1,15'],
            'aiFile' => ['nullable', 'file', 'extensions:'.implode(',', LessonMaterial::EXTENSIONS), 'max:'.LessonMaterial::MAX_KILOBYTES],
        ], [
            'aiPrompt.required_without' => 'Descreva o assunto ou envie o arquivo da aula.',
            'aiFile.extensions' => 'Envie um PDF, Word (.docx), PowerPoint (.pptx) ou arquivo de texto.',
        ], ['aiPrompt' => 'assunto', 'aiCount' => 'quantidade de perguntas', 'aiFile' => 'arquivo da aula']);

        $written = array_values(array_filter($this->questions, fn (array $question) => trim((string) $question['prompt']) !== ''));
        $room = self::MAX_QUESTIONS - count($written);

        if ($room < 1) {
            $this->addError('aiPrompt', 'O limite de '.self::MAX_QUESTIONS.' perguntas foi atingido. Remova alguma antes de gerar mais.');

            return;
        }

        /** @var User $teacher */
        $teacher = Auth::user();

        try {
            AssistantQuota::spend($teacher);
            set_time_limit(150);

            $generated = $assistant->questions(
                (string) $data['aiPrompt'],
                min((int) $data['aiCount'], $room),
                $this->aiFile ? LessonMaterial::fromUpload($this->aiFile) : null,
            );
        } catch (AssistantException $exception) {
            $this->addError('aiPrompt', $exception->getMessage());

            return;
        } finally {
            $this->aiFile?->delete();
            $this->reset('aiFile');
        }

        app(RecordAuditLog::class)->handle($teacher, 'classroom.ai_used', $this->assistantClassroom(), ['kind' => 'perguntas', 'count' => count($generated)]);

        $this->questions = [...$written, ...array_slice($generated, 0, $room)];
        $this->reset('aiPrompt');
        $this->dispatch('toast', message: count($generated) === 1
            ? '1 pergunta gerada. Revise antes de salvar.'
            : count($generated).' perguntas geradas. Revise antes de salvar.');
    }
}
