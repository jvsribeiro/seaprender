<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequirePasswordChange
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user?->must_change_password && ! $request->routeIs('password.change')) {
            // Like the login, it remembers the page the person wanted, such as an activity opened from Teams. A file
            // is not a page: it would download and leave the person on the form, as if nothing had been saved.
            return $request->routeIs('posts.attachment', 'forms.file')
                ? redirect()->route('password.change')
                : redirect()->guest(route('password.change'));
        }

        return $next($request);
    }
}
