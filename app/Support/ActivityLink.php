<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * The addresses a teacher copies and sends outside the app, such as in Teams.
 */
class ActivityLink
{
    /** Pages that open one activity. Each of them only opens for people of the class. */
    public const ROUTES = ['posts.show', 'quizzes.show', 'forms.show', 'quizzes.live'];

    /**
     * Whether the visitor came through one of these addresses and has to log in before it opens.
     */
    public static function waitsForLogin(): bool
    {
        $address = session('url.intended');

        return is_string($address) && in_array(
            rescue(fn (): ?string => Route::getRoutes()->match(Request::create($address))->getName(), report: false),
            self::ROUTES,
            true,
        );
    }
}
