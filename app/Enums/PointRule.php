<?php

namespace App\Enums;

/**
 * Points of the classroom shop. Quizzes, forms and live games start with these values and the
 * teacher may change them in each activity. What the students answer on the mural always uses them.
 */
enum PointRule: string
{
    case QuizCompleted = 'quiz_completed';
    case FormSubmitted = 'form_submitted';
    case ReflectionSubmitted = 'reflection_submitted';
    case PollVoted = 'poll_voted';
    case WordsSent = 'words_sent';
    case CardsReviewed = 'cards_reviewed';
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
            self::WordsSent => 'Participou de uma nuvem de palavras',
            self::CardsReviewed => 'Terminou os cartões de revisão',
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
            self::WordsSent => 'Uma vez por nuvem, no primeiro envio.',
            self::CardsReviewed => 'Uma vez por conjunto de cartões, ao chegar ao fim.',
            self::LivePlayed => 'Valor de cada partida nova, para quem respondeu pelo menos uma pergunta.',
            self::LiveFirst, self::LiveSecond, self::LiveThird => 'Bônus somado à participação.',
        };
    }

    public function defaultPoints(): int
    {
        return match ($this) {
            self::QuizCompleted, self::FormSubmitted => 10,
            self::ReflectionSubmitted, self::CardsReviewed, self::LivePlayed, self::LiveThird => 5,
            self::PollVoted, self::WordsSent => 2,
            self::LiveFirst => 15,
            self::LiveSecond => 10,
        };
    }
}
