<?php

namespace App\Notifications;

use App\Models\Assessment;
use App\Models\Classroom;
use App\Models\FinalReview;
use App\Models\LiveQuiz;
use App\Models\Post;
use Illuminate\Notifications\Notification;

/**
 * A line in the bell: points earned, something new on the mural or on the trail, a prize to hand over or a request to join.
 *
 * Every notice links to a page of the classroom, which checks access again when it is opened.
 */
class ClassroomNotice extends Notification
{
    public const POINTS = 'points';

    public const ACTIVITY = 'activity';

    public const REDEMPTION = 'redemption';

    public const ENROLLMENT = 'enrollment';

    public function __construct(
        public string $kind,
        public Classroom $classroom,
        public string $title,
        public string $body,
        public string $url,
        public string $icon,
    ) {}

    public static function pointsEarned(Classroom $classroom, int $points, string $reason): self
    {
        return new self(
            self::POINTS,
            $classroom,
            '+'.$points.' '.($points === 1 ? 'SenaCoin' : 'SenaCoins'),
            $reason,
            route('classrooms.show', [$classroom, 'aba' => 'loja'], absolute: false),
            'coin',
        );
    }

    public static function activityPublished(Post $post): self
    {
        return new self(
            self::ACTIVITY,
            $post->classroom,
            'Novo no mural: '.($post->liveQuiz?->isQuestionGame() ? 'Se Pergunta' : $post->type->label()),
            $post->title,
            route('classrooms.show', $post->classroom, absolute: false).'#post-'.$post->id,
            $post->type->sprite(),
        );
    }

    public static function answersPublished(LiveQuiz $room): self
    {
        return new self(
            self::ACTIVITY,
            $room->classroom,
            'Gabarito liberado',
            $room->title.': veja as respostas certas e as explicações.',
            route('quizzes.live', $room, absolute: false),
            'star',
        );
    }

    public static function questionAnswered(Post $post): self
    {
        return new self(
            self::ACTIVITY,
            $post->classroom,
            'Sua dúvida foi respondida',
            $post->title,
            route('classrooms.show', $post->classroom, absolute: false).'#post-'.$post->id,
            $post->type->sprite(),
        );
    }

    public static function rewardRedeemed(Classroom $classroom, string $student, string $reward): self
    {
        return new self(
            self::REDEMPTION,
            $classroom,
            'Pedido de resgate',
            "{$student} resgatou {$reward}. Entregue e marque na lojinha.",
            route('classrooms.show', [$classroom, 'aba' => 'loja'], absolute: false),
            'chest',
        );
    }

    public static function redemptionSettled(Classroom $classroom, string $reward, bool $delivered, int $cost): self
    {
        return new self(
            self::REDEMPTION,
            $classroom,
            $delivered ? 'Brinde entregue' : 'Resgate cancelado',
            $delivered ? $reward : "{$reward}. Os {$cost} SenaCoins voltaram para o seu saldo.",
            route('classrooms.show', [$classroom, 'aba' => 'loja'], absolute: false),
            'chest',
        );
    }

    public static function enrollmentRequested(Classroom $classroom, string $student): self
    {
        return new self(
            self::ENROLLMENT,
            $classroom,
            'Pedido para entrar na turma',
            "{$student} quer entrar. Aprove ou recuse na aba Aprovação de alunos.",
            route('classrooms.show', [$classroom, 'aba' => 'aprovacao'], absolute: false),
            'users',
        );
    }

    public static function enrollmentReviewed(Classroom $classroom, bool $approved): self
    {
        return new self(
            self::ENROLLMENT,
            $classroom,
            $approved ? 'Entrada aprovada' : 'Pedido recusado',
            $approved ? 'O professor liberou a sua entrada. Bons estudos!' : 'O professor não aprovou a sua entrada. Fale com ele se achar que foi engano.',
            $approved ? route('classrooms.show', $classroom, absolute: false) : route('classrooms.index', absolute: false),
            $approved ? 'check' : 'users',
        );
    }

    public static function aptitudesAssessed(Assessment $assessment): self
    {
        return new self(
            self::ACTIVITY,
            $assessment->classroom,
            'Nova avaliação na sua trilha',
            $assessment->title,
            route('classrooms.show', [$assessment->classroom, 'aba' => 'trilha'], absolute: false),
            'trail',
        );
    }

    public static function finalReviewDelivered(FinalReview $review): self
    {
        return new self(
            self::ACTIVITY,
            $review->classroom,
            'Seu relatório final chegou',
            'Veja o parecer do professor e o seu mapa de aptidões.',
            route('classrooms.show', [$review->classroom, 'aba' => 'trilha'], absolute: false),
            'trail',
        );
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array{kind: string, classroom_id: int, classroom: string, title: string, body: string, url: string, icon: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->kind,
            'classroom_id' => $this->classroom->id,
            'classroom' => $this->classroom->name,
            'title' => $this->title,
            'body' => $this->body,
            'url' => $this->url,
            'icon' => $this->icon,
        ];
    }
}
