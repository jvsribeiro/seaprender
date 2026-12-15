<?php

namespace App\Actions\Forms;

use App\Actions\Classrooms\ActivityPoints;
use App\Actions\RecordAuditLog;
use App\Enums\FormQuestionType;
use App\Models\Form;
use App\Models\FormResponse;
use App\Models\User;
use App\Support\FormFile;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class SubmitFormResponse
{
    private const MAX_COUNTER = 1_000_000;

    public function __construct(
        private RecordAuditLog $recordAuditLog,
        private ActivityPoints $activityPoints,
    ) {}

    /**
     * Store the answers of a student, once. Sending again returns the first submission untouched.
     *
     * The answers are checked against the questions stored on the form. The typing counters come
     * from the browser and are never trusted: they only decide whether the answer gets flagged.
     * On a form that allows pasting they mean nothing, so they are not kept and nothing is flagged.
     *
     * @param  array<int|string, mixed>  $answers  Answer of each question, keyed by question position.
     * @param  array<int|string, mixed>  $typing  Characters typed and paste attempts blocked, keyed by question position.
     * @param  array<int|string, mixed>  $files  File of each question that asks for one, keyed by question position.
     *
     * @throws ValidationException
     */
    public function handle(User $student, Form $form, array $answers, array $typing = [], array $files = []): FormResponse
    {
        Gate::forUser($student)->authorize('view', $form->classroom);
        abort_unless($student->isStudent(), 403);

        $stored = [];

        try {
            return $this->store($student, $form, $answers, $typing, $files, $stored);
        } catch (Throwable $exception) {
            // Without the answer nothing points to the files, so they cannot stay behind.
            FormFile::delete($stored);

            throw $exception;
        }
    }

    /**
     * @param  array<int|string, mixed>  $answers
     * @param  array<int|string, mixed>  $typing
     * @param  array<int|string, mixed>  $files
     * @param  list<string>  $stored  Paths of the files kept so far.
     *
     * @throws ValidationException
     */
    private function store(User $student, Form $form, array $answers, array $typing, array $files, array &$stored): FormResponse
    {
        return DB::transaction(function () use ($student, $form, $answers, $typing, $files, &$stored) {
            $form = Form::query()->lockForUpdate()->findOrFail($form->id);

            $existing = $form->responses()->where('user_id', $student->id)->first();
            if ($existing) {
                return $existing;
            }

            if (! $form->classroom->isActive()) {
                throw ValidationException::withMessages(['answers' => 'A turma foi encerrada e não recebe mais respostas.']);
            }

            if (! $form->isPublished()) {
                throw ValidationException::withMessages(['answers' => $form->isClosed()
                    ? 'Este formulário foi encerrado e não recebe mais respostas.'
                    : 'Este formulário ainda não foi publicado.']);
            }

            $answers = array_map(function (mixed $answer) use ($form, &$stored): mixed {
                if ($answer instanceof UploadedFile) {
                    $answer = FormFile::store($answer, $form);
                    $stored[] = $answer['path'];
                }

                return $answer;
            }, $this->validated($form, $answers, $files));
            $typing = $form->allow_paste ? null : $this->counters($form, $typing);

            $flagged = false;
            foreach ($answers as $index => $answer) {
                $flagged = $flagged || FormResponse::pasteSignal($answer, $typing[$index] ?? null) !== null;
            }

            $response = $form->responses()->create([
                'user_id' => $student->id,
                'answers' => $answers,
                'typing' => $typing,
                'flagged' => $flagged,
            ]);

            $this->recordAuditLog->handle($student, 'form.answered', $form, ['title' => $form->title]);
            $this->activityPoints->afterFormResponse($form, $response);

            return $response;
        });
    }

    /**
     * @param  array<int|string, mixed>  $answers
     * @param  array<int|string, mixed>  $files
     * @return list<int|list<int>|string|UploadedFile|null>
     *
     * @throws ValidationException
     */
    private function validated(Form $form, array $answers, array $files): array
    {
        $data = [];
        $rules = [];
        $labels = [];

        foreach ($form->questions as $index => $question) {
            $type = FormQuestionType::from($question['type']);
            $presence = $question['required'] ? 'required' : 'nullable';
            $value = $answers[$index] ?? null;
            $key = "answers.{$index}";
            $labels[$key] = $labels["{$key}.*"] = 'pergunta '.($index + 1);

            if ($type === FormQuestionType::Multiple) {
                $data[$index] = is_array($value) ? array_values($value) : $value;
                $rules[$key] = [$presence, 'array', 'max:'.count($question['options'])];
                $rules["{$key}.*"] = ['integer', 'distinct', Rule::in(array_keys($question['options']))];
            } elseif ($type === FormQuestionType::Choice) {
                $data[$index] = $value === '' ? null : $value;
                $rules[$key] = [$presence, 'integer', Rule::in(array_keys($question['options']))];
            } elseif ($type === FormQuestionType::File) {
                $data[$index] = ($files[$index] ?? null) instanceof UploadedFile ? $files[$index] : null;
                $rules[$key] = [$presence, function (string $attribute, UploadedFile $file, Closure $fail): void {
                    if ($problem = FormFile::problem($file)) {
                        $fail($problem);
                    }
                }];
            } else {
                $data[$index] = is_string($value) ? trim(str_replace(["\r\n", "\r"], "\n", $value)) : $value;
                $rules[$key] = [$presence, 'string', 'max:'.$type->maxLength()];
            }
        }

        $invalid = 'A resposta da :attribute é inválida.';

        $validated = Validator::make(['answers' => $data], $rules, [
            'required' => 'Responda a :attribute.',
            'max' => ['string' => 'A resposta da :attribute aceita até :max caracteres.', 'array' => $invalid],
            'in' => 'Escolha uma alternativa que exista na :attribute.',
            'integer' => $invalid,
            'array' => $invalid,
            'string' => $invalid,
            'distinct' => $invalid,
        ], $labels)->validate()['answers'] ?? [];

        $clean = [];
        foreach ($form->questions as $index => $question) {
            $value = $validated[$index] ?? null;

            $clean[] = match (FormQuestionType::from($question['type'])) {
                FormQuestionType::Multiple => collect($value)->map(fn (mixed $option): int => (int) $option)->sort()->values()->all(),
                FormQuestionType::Choice => $value === null ? null : (int) $value,
                FormQuestionType::File => $value,
                default => $value === null || $value === '' ? null : (string) $value,
            };
        }

        return $clean;
    }

    /**
     * @param  array<int|string, mixed>  $typing
     * @return list<array{typed: int, blocked: int}|null>
     */
    private function counters(Form $form, array $typing): array
    {
        $counters = [];

        foreach ($form->questions as $index => $question) {
            $entry = is_array($typing[$index] ?? null) ? $typing[$index] : [];

            $counters[] = FormQuestionType::from($question['type'])->isText()
                ? ['typed' => $this->counter($entry['typed'] ?? 0), 'blocked' => $this->counter($entry['blocked'] ?? 0)]
                : null;
        }

        return $counters;
    }

    private function counter(mixed $value): int
    {
        return is_numeric($value) ? max(0, min((int) $value, self::MAX_COUNTER)) : 0;
    }
}
