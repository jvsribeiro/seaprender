<?php

namespace App\Support\Ai;

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Hourly limit of AI requests per teacher, so a stuck button or a shared account cannot run up the bill.
 */
final class AssistantQuota
{
    public const PER_HOUR = 30;

    /**
     * @throws AssistantException
     */
    public static function spend(User $user): void
    {
        $key = "lesson-assistant:{$user->id}";

        if (RateLimiter::tooManyAttempts($key, self::PER_HOUR)) {
            throw new AssistantException('Você usou a IA muitas vezes na última hora. Tente de novo mais tarde.');
        }

        RateLimiter::hit($key, 3600);
    }
}
