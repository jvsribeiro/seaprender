<?php

namespace App\Actions\Forms;

use App\Actions\RecordAuditLog;
use App\Enums\FormQuestionType;
use App\Enums\PointTiming;
use App\Models\Classroom;
use App\Models\Form;
use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SaveForm
{
    public function __construct(private RecordAuditLog $recordAuditLog) {}

    /**
     * Create or update a form. Once a student has answered, the questions are frozen:
     * answers are stored by question position and must keep pointing to the same question.
     *
     * @param  array{title: string, description: ?string, allow_paste?: bool, points?: int, points_timing?: PointTiming}  $attributes
     * @param  array<int, array{type: string, prompt: string, required?: bool, options?: list<string>}>  $questions
     *
     * @throws ValidationException
     */
    public function handle(User $author, Classroom $classroom, ?Form $form, array $attributes, array $questions): Form
    {
        Gate::forUser($author)->authorize('manage', $classroom);

        $questions = self::normalize($questions);

        return DB::transaction(function () use ($author, $classroom, $form, $attributes, $questions) {
            $classroom = Classroom::query()->findOrFail($classroom->id);

            if (! $classroom->isActive()) {
                throw ValidationException::withMessages(['title' => 'Reative a turma para salvar formulários.']);
            }

            if ($form) {
                $form = Form::query()->where('classroom_id', $classroom->id)->lockForUpdate()->findOrFail($form->id);

                if (self::normalize($form->questions) !== $questions && $form->responses()->exists()) {
                    throw ValidationException::withMessages(['questions' => 'Este formulário já tem respostas. Só o título e a descrição podem mudar.']);
                }
            } else {
                $form = new Form(['author_id' => $author->id]);
                $form->classroom_id = $classroom->id;
            }

            $form->fill([
                'title' => $attributes['title'],
                'description' => $attributes['description'] ?: null,
                'questions' => $questions,
                ...array_intersect_key($attributes, array_flip(['allow_paste', 'points', 'points_timing'])),
            ])->save();

            // The post on the feed repeats the title and the description, so it follows later edits.
            if (! $form->isDraft()) {
                Post::query()->where('form_id', $form->id)->update(['title' => $form->title, 'body' => $form->description]);
            }

            $this->recordAuditLog->handle($author, 'form.saved', $form, ['title' => $form->title]);

            return $form;
        });
    }

    /**
     * Keep only the known keys of each question, in a fixed order, so two versions compare with ===.
     *
     * @param  array<int, mixed>  $questions
     * @return list<array{type: string, prompt: string, required: bool, options: list<string>}>
     *
     * @throws ValidationException
     */
    public static function normalize(array $questions): array
    {
        $normalized = [];

        foreach (array_values($questions) as $index => $question) {
            $type = is_array($question) ? FormQuestionType::tryFrom((string) ($question['type'] ?? '')) : null;

            if ($type === null) {
                throw ValidationException::withMessages(["questions.{$index}.type" => 'Escolha o tipo da pergunta.']);
            }

            $options = $type->hasOptions() && is_array($question['options'] ?? null)
                ? array_values(array_map(fn (mixed $option): string => is_scalar($option) ? (string) $option : '', $question['options']))
                : [];

            if ($type->hasOptions() && (count($options) < FormQuestionType::MIN_OPTIONS || count($options) > FormQuestionType::MAX_OPTIONS)) {
                throw ValidationException::withMessages(["questions.{$index}.options" => 'Informe de 2 a 8 alternativas.']);
            }

            $normalized[] = [
                'type' => $type->value,
                'prompt' => is_scalar($question['prompt'] ?? null) ? (string) $question['prompt'] : '',
                'required' => (bool) ($question['required'] ?? false),
                'options' => $options,
            ];
        }

        if ($normalized === [] || count($normalized) > Form::MAX_QUESTIONS) {
            throw ValidationException::withMessages(['questions' => 'Adicione de 1 a '.Form::MAX_QUESTIONS.' perguntas.']);
        }

        return $normalized;
    }
}
