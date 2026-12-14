<?php

namespace App\Enums;

/**
 * When the points of an activity reach the students: as soon as they finish, or when the teacher releases them.
 */
enum PointTiming: string
{
    case Instant = 'instant';
    case Later = 'later';

    public function label(): string
    {
        return match ($this) {
            self::Instant => 'Na hora',
            self::Later => 'Quando eu liberar',
        };
    }
}
