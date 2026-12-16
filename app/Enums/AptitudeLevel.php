<?php

namespace App\Enums;

/**
 * How far a student shows an aptitude. The words describe what the teacher sees, without praise or blame,
 * and each level is one step above the previous one. The steps are an order, not a grade: never average them.
 */
enum AptitudeLevel: int
{
    case NotYet = 1;
    case WithHelp = 2;
    case OnTheirOwn = 3;
    case Beyond = 4;

    public function label(): string
    {
        return match ($this) {
            self::NotYet => 'Ainda não mostra',
            self::WithHelp => 'Mostra com ajuda',
            self::OnTheirOwn => 'Faz por conta própria',
            self::Beyond => 'Vai além',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::NotYet => 'Não aparece no que o aluno faz, nem em situações simples.',
            self::WithHelp => 'Aparece só em parte, ou quando alguém apoia.',
            self::OnTheirOwn => 'Aparece completa na situação combinada, sem apoio.',
            self::Beyond => 'O aluno usa em situações novas e explica como fez.',
        };
    }

    /**
     * The student shows the whole aptitude without help, which is what the class expects of everyone.
     */
    public function isReached(): bool
    {
        return $this->value >= self::OnTheirOwn->value;
    }
}
