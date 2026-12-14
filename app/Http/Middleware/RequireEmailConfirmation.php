<?php

namespace App\Http\Middleware;

use App\Support\EmailConfirmation;
use Closure;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends an account that did not confirm the e-mail to the confirmation page, while the administration asks for it.
 */
class RequireEmailConfirmation extends EnsureEmailIsVerified
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     * @param  string|null  $redirectToRoute
     */
    public function handle($request, Closure $next, $redirectToRoute = null): Response
    {
        $user = $request->user();

        // The setting is read only for the few accounts still waiting, not on every page of everyone else.
        if ($user instanceof MustVerifyEmail && ! $user->hasVerifiedEmail() && ! EmailConfirmation::required()) {
            return $next($request);
        }

        return parent::handle($request, $next, $redirectToRoute);
    }
}
