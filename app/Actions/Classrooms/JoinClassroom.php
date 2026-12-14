<?php

namespace App\Actions\Classrooms;

use App\Enums\ClassroomStatus;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class JoinClassroom
{
    private const MAX_FAILED_ATTEMPTS_PER_MINUTE = 10;

    private const MAX_FAILED_ATTEMPTS_PER_HOUR = 30;

    public function __construct(private EnrollInClassroom $enrollInClassroom) {}

    /**
     * Ask to enter a classroom with the code handed out by the teacher. It is the only way a student asks on their own,
     * and the teacher approves the request in the "Aprovação de alunos" tab.
     *
     * @param  Classroom|null  $expected  The classroom chosen in the catalog. A code of another classroom is refused like a wrong one.
     *
     * @throws ValidationException
     */
    public function handle(User $user, string $code, ?Classroom $expected = null): Enrollment
    {
        if ($message = $this->blockedMessage($user)) {
            throw ValidationException::withMessages(['code' => $message]);
        }

        $classroom = $this->find($code);

        if (! $classroom || ($expected && ! $classroom->is($expected))) {
            $this->recordMiss($user);

            throw ValidationException::withMessages(['code' => 'Código inválido. Confira com o professor.']);
        }

        return $this->enrollInClassroom->handle($user, $classroom);
    }

    /**
     * Look a code up for an invite link. A wrong code counts as a failed attempt, so links cannot be used to guess codes.
     */
    public function lookup(User $user, string $code): ?Classroom
    {
        if ($this->blockedMessage($user)) {
            return null;
        }

        return $this->find($code) ?? tap(null, fn () => $this->recordMiss($user));
    }

    private function find(string $code): ?Classroom
    {
        return Classroom::where('enrollment_code', Str::upper(trim($code)))
            ->where('status', ClassroomStatus::Active)
            ->first();
    }

    private function blockedMessage(User $user): ?string
    {
        return match (true) {
            RateLimiter::tooManyAttempts("join-classroom:{$user->id}", self::MAX_FAILED_ATTEMPTS_PER_MINUTE) => 'Muitas tentativas. Aguarde um minuto e tente de novo.',
            RateLimiter::tooManyAttempts("join-classroom-hour:{$user->id}", self::MAX_FAILED_ATTEMPTS_PER_HOUR) => 'Muitas tentativas. Peça o código ao professor e tente de novo mais tarde.',
            default => null,
        };
    }

    private function recordMiss(User $user): void
    {
        RateLimiter::hit("join-classroom:{$user->id}");
        RateLimiter::hit("join-classroom-hour:{$user->id}", 3600);
    }
}
