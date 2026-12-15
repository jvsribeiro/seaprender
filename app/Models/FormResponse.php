<?php

namespace App\Models;

use Database\Factories\FormResponseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property list<int|list<int>|string|array{path: string, name: string, size: int}|null> $answers Answer of each question, in the order of the form.
 * @property list<array{typed: int, blocked: int}|null>|null $typing What the browser reported about each text answer.
 */
#[Fillable(['form_id', 'user_id', 'answers', 'typing', 'flagged'])]
class FormResponse extends Model
{
    /** @use HasFactory<FormResponseFactory> */
    use HasFactory;

    /**
     * Shorter texts are never compared with the typing counter: a few characters prove nothing.
     */
    private const PASTE_MIN_LENGTH = 15;

    /**
     * Share of the text that must have been typed in the field. Deleting and retyping only raises the counter.
     */
    private const PASTE_TYPED_RATIO = 0.7;

    /**
     * Why a text answer looks pasted, or null when nothing suggests it.
     *
     * The counters are reported by the browser, so this is a hint for the teacher and never a proof.
     *
     * @param  array{typed?: int, blocked?: int}|null  $typing
     */
    public static function pasteSignal(mixed $answer, ?array $typing): ?string
    {
        if ($typing === null) {
            return null;
        }

        $blocked = (int) ($typing['blocked'] ?? 0);

        if ($blocked > 0) {
            return $blocked === 1
                ? 'O navegador bloqueou 1 tentativa de colar texto.'
                : "O navegador bloqueou {$blocked} tentativas de colar texto.";
        }

        $length = is_string($answer) ? mb_strlen($answer) : 0;

        if ($length >= self::PASTE_MIN_LENGTH && (int) ($typing['typed'] ?? 0) < $length * self::PASTE_TYPED_RATIO) {
            return 'O texto é maior do que o que foi digitado no campo.';
        }

        return null;
    }

    /**
     * Why the answer to the question at this position looks pasted, or null.
     */
    public function pasteSignalFor(int $index): ?string
    {
        return self::pasteSignal($this->answers[$index] ?? null, $this->typing[$index] ?? null);
    }

    /**
     * File sent to the question at this position, or null.
     *
     * @return array{path: string, name: string, size: int}|null
     */
    public function fileAt(int $index): ?array
    {
        $answer = $this->answers[$index] ?? null;

        return is_array($answer) && isset($answer['path'], $answer['name'], $answer['size']) ? $answer : null;
    }

    /**
     * @return list<string>
     */
    public function filePaths(): array
    {
        return collect(array_keys($this->answers))
            ->map(fn (int $index): ?string => $this->fileAt($index)['path'] ?? null)
            ->filter()->values()->all();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'answers' => 'array',
            'typing' => 'array',
            'flagged' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Form, $this>
     */
    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
