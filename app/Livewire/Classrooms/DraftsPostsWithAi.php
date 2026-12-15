<?php

namespace App\Livewire\Classrooms;

use App\Contracts\LessonAssistant;
use App\Support\Ai\LessonMaterial;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;

/**
 * AI drafting in the mural composer. The assistant only fills the title and the text: the teacher reviews the
 * draft, and publishing stays a teacher's click.
 */
trait DraftsPostsWithAi
{
    use AsksAssistant;

    /** Draft as it was before the AI rewrote it, kept so the teacher can undo. */
    public ?string $bodyBeforeAi = null;

    /** Title before the AI wrote a whole post. */
    public ?string $titleBeforeAi = null;

    /** The composer opened to write the post from a lesson file with AI: the file comes first. */
    public bool $aiFromFile = false;

    /** What the teacher wants the AI to stress in the post (optional). */
    public string $aiPostPrompt = '';

    /** What the teacher says about the subject of a study tip. */
    public string $tipSubject = '';

    /** @var UploadedFile|null Lesson file the AI reads to write a study tip. It is never published. */
    public $tipFile = null;

    /**
     * Rewrite the draft so it reads clearly for the class.
     */
    public function enrichWithAi(LessonAssistant $assistant): void
    {
        $this->authorizeAssistant($assistant);

        $this->validate([
            'title' => ['nullable', 'string', 'max:160'],
            'body' => ['nullable', 'string', 'max:5000'],
        ], [], ['title' => 'título', 'body' => 'texto']);

        if (trim($this->title.$this->body) === '') {
            $this->addError('body', 'Escreva um título ou um rascunho para a IA melhorar.');

            return;
        }

        $enriched = $this->askAssistant(fn (): string => $assistant->enrich($this->title, $this->body), 'body', 'texto do mural');

        if ($enriched !== null) {
            $this->bodyBeforeAi = $this->body;
            $this->titleBeforeAi = null;
            $this->body = $enriched;
            $this->dispatch('toast', message: 'Texto melhorado. Revise antes de publicar.');
        }
    }

    /**
     * Write the post from the lesson file chosen in the composer. The file goes to the class with the post.
     */
    public function draftFromFile(LessonAssistant $assistant): void
    {
        $this->authorizeAssistant($assistant);

        $this->validate([
            'attachment' => ['required', ...self::lessonFileRules()],
            'aiPostPrompt' => ['nullable', 'string', 'max:500'],
        ], [
            'attachment.required' => 'Escolha o arquivo da aula para a IA ler.',
            'attachment.extensions' => 'A IA lê PDF, Word (.docx), PowerPoint (.pptx) ou arquivo de texto.',
        ], ['attachment' => 'arquivo', 'aiPostPrompt' => 'pedido']);

        $this->useDraft(
            $this->askAssistant(fn (): array => $assistant->post($this->aiPostPrompt, LessonMaterial::fromUpload($this->attachment)), 'attachment', 'publicação a partir de arquivo'),
            'Rascunho pronto. Revise e clique em Publicar.',
        );
    }

    /**
     * Write a study tip from what the teacher says about the subject, from the lesson file or from both.
     */
    public function draftTip(LessonAssistant $assistant): void
    {
        $this->authorizeAssistant($assistant);

        $this->validate([
            'tipSubject' => ['nullable', 'required_without:tipFile', 'string', 'max:1000'],
            'tipFile' => ['nullable', ...self::lessonFileRules()],
        ], [
            'tipSubject.required_without' => 'Fale sobre o assunto ou escolha o arquivo da aula.',
            'tipFile.extensions' => 'A IA lê PDF, Word (.docx), PowerPoint (.pptx) ou arquivo de texto.',
        ], ['tipSubject' => 'assunto', 'tipFile' => 'arquivo']);

        $this->useDraft(
            $this->askAssistant(fn (): array => $assistant->tip($this->tipSubject, $this->tipFile ? LessonMaterial::fromUpload($this->tipFile) : null), 'tip', 'dica da matéria'),
            'Dica pronta. Revise e clique em Publicar.',
        );
    }

    public function removeTipFile(): void
    {
        $this->tipFile?->delete();
        $this->reset('tipFile');
    }

    public function undoEnrich(): void
    {
        Gate::authorize('manage', $this->classroom);

        if ($this->bodyBeforeAi !== null) {
            $this->body = $this->bodyBeforeAi;
            $this->bodyBeforeAi = null;
        }

        if ($this->titleBeforeAi !== null) {
            $this->title = $this->titleBeforeAi;
            $this->titleBeforeAi = null;
        }
    }

    /**
     * Fill the composer with a whole post, keeping what was there for the undo button.
     *
     * @param  array{title: string, body: string}|null  $draft
     */
    private function useDraft(?array $draft, string $message): void
    {
        if ($draft === null) {
            return;
        }

        $this->titleBeforeAi = $this->title;
        $this->bodyBeforeAi = $this->body;
        $this->title = $draft['title'];
        $this->body = $draft['body'];
        $this->dispatch('toast', message: $message);
    }
}
