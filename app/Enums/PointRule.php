<?php

namespace App\Enums;

/**
 * Points of the classroom shop. Quizzes, forms and live games start with these values and the
 * teacher may change them in each activity. Reflections and polls always use them.
 */
enum PointRule: string
{
    case QuizCompleted = 'quiz_completed';
    case FormSubmitted = 'form_submitted';
    case ReflectionSubmitted = 'reflection_submitted';
    case PollVoted = 'poll_voted';
    case LivePlayed = 'live_played';
    case LiveFirst = 'live_first';
    case LiveSecond = 'live_second';
    case LiveThird = 'live_third';

    public const MAX_POINTS = 1000;

    public function label(): string
    {
        return match ($this) {
            self::QuizCompleted => 'Respondeu um quiz',
            self::FormSubmitted => 'Enviou um formulário',
            self::ReflectionSubmitted => 'Enviou a reflexão da aula',
            self::PollVoted => 'Votou em uma votação',
            self::LivePlayed => 'Jogou uma partida ao vivo',
            self::LiveFirst => '1º lugar na partida ao vivo',
            self::LiveSecond => '2º lugar na partida ao vivo',
            self::LiveThird => '3º lugar na partida ao vivo',
        };
    }

    public function hint(): string
    {
        return match ($this) {
            self::QuizCompleted => 'Valor de cada quiz novo. O aluno ganha a parte que acertou.',
            self::FormSubmitted => 'Valor de cada formulário novo, para quem enviar.',
            self::ReflectionSubmitted => 'Uma vez por reflexão, no primeiro envio.',
            self::PollVoted => 'Uma vez por votação.',
            self::LivePlayed => 'Valor de cada partida nova, para quem respondeu pelo menos uma pergunta.',
            self::LiveFirst, self::LiveSecond, self::LiveThird => 'Bônus somado à participação.',
        };
    }

    public function defaultPoints(): int
    {
        return match ($this) {
            self::QuizCompleted, self::FormSubmitted => 10,
            self::ReflectionSubmitted, self::LivePlayed, self::LiveThird => 5,
            self::PollVoted => 2,
            self::LiveFirst => 15,
            self::LiveSecond => 10,
        };
    }
}
