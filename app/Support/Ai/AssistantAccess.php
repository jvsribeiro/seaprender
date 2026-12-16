<?php

namespace App\Support\Ai;

use App\Contracts\LessonAssistant;
use App\Models\Setting;
use App\Models\User;

/**
 * Who gets the AI. The administration turns it on or off for every teacher, and each teacher turns it off for
 * themselves. Both start on, and nothing shows up until a provider is connected.
 */
class AssistantAccess
{
    public const SETTING = 'lesson_assistant';

    public function __construct(private LessonAssistant $assistant) {}

    public function isConnected(): bool
    {
        return $this->assistant->isAvailable();
    }

    public function isOnForSite(): bool
    {
        return (bool) (Setting::query()->firstWhere('key', self::SETTING)?->value ?? true);
    }

    /**
     * Whether nobody turned the AI off for this person, connected or not.
     */
    public function isOnFor(User $user): bool
    {
        return $user->ai_enabled && $this->isOnForSite();
    }

    /**
     * Whether this person can ask the AI for something right now.
     */
    public function allows(User $user): bool
    {
        return $this->isConnected() && $this->isOnFor($user);
    }
}
