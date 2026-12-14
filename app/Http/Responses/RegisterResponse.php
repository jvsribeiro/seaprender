<?php

namespace App\Http\Responses;

use Illuminate\Http\RedirectResponse;
use Laravel\Fortify\Http\Responses\RegisterResponse as FortifyRegisterResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * A new account that may enter right away, because the e-mail confirmation is off, opens the dashboard with the same
 * "Fase iniciada!" curtain as a login. One that still has to confirm goes to the confirmation page without it.
 */
class RegisterResponse extends FortifyRegisterResponse
{
    public function toResponse($request): Response
    {
        $response = parent::toResponse($request);

        if ($response instanceof RedirectResponse && $request->user()?->hasVerifiedEmail()) {
            $response->with('entrance', $request->user()->firstName());
        }

        return $response;
    }
}
