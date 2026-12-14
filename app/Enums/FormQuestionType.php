<?php

namespace App\Enums;

enum FormQuestionType: string
{
    case Choice = 'choice';
    case Multiple = 'multiple';
    case Short = 'short';
    case Essay = 'essay';

    public const MIN_OPTIONS = 2;

    public const MAX_OPTIONS = 8;

    public function label(): string
    {
        return match ($this) {
            self::Choice => 'Assinalar uma',
            self::Multiple => 'Assinalar várias',
            self::Short => 'Resposta curta',
            self::Essay => 'Texto',
        };
    }

    public function hint(): string
    {
        return match ($this) {
            self::Choice => 'O aluno marca uma única alternativa.',
            self::Multiple => 'O aluno pode marcar mais de uma alternativa.',
            self::Short => 'Resposta dissertativa de poucas linhas, com até 500 caracteres.',
            self::Essay => 'Texto mais longo, como uma redação ou um relato, com até 5000 caracteres.',
        };
    }

    public function hasOptions(): bool
    {
        return $this === self::Choice || $this === self::Multiple;
    }

    /**
     * Text answers are typed by the student, with pasting blocked in the browser.
     */
    public function isText(): bool
    {
        return ! $this->hasOptions();
    }

    public function maxLength(): int
    {
        return match ($this) {
            self::Short => 500,
            self::Essay => 5000,
            self::Choice, self::Multiple => 0,
        };
    }
}
