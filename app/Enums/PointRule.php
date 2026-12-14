<?php

namespace App\Enums;

/**
 * Points the shop grants on its own when a student takes part in the class.
 */
enum PointRule: string
{
    case QuizCompleted = 'quiz_completed';
    case QuizPerfect = 'quiz_perfect';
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
            self::QuizPerfect => 'Acertou todas as perguntas do quiz',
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
            self::QuizCompleted => 'Uma vez por quiz publicado no mural.',
            self::QuizPerfect => 'Bônus somado aos pontos do quiz.',
            self::FormSubmitted => 'Uma vez por formulário enviado.',
            self::ReflectionSubmitted => 'Uma vez por reflexão, no primeiro envio.',
            self::PollVoted => 'Uma vez por votação.',
            self::LivePlayed => 'Para quem respondeu pelo menos uma pergunta.',
            self::LiveFirst, self::LiveSecond, self::LiveThird => 'Bônus somado aos pontos de participação.',
        };
    }

    public function defaultPoints(): int
    {
        return match ($this) {
            self::QuizCompleted, self::FormSubmitted => 10,
            self::QuizPerfect, self::ReflectionSubmitted, self::LivePlayed, self::LiveThird => 5,
            self::PollVoted => 2,
            self::LiveFirst => 15,
            self::LiveSecond => 10,
        };
    }
}
