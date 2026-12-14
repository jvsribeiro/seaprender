<?php

namespace App\Http\Responses;

use Illuminate\Http\RedirectResponse;
use Laravel\Fortify\Http\Responses\LoginResponse as FortifyLoginResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fortify's answer to the right password, plus the first name for the "Fase iniciada!" curtain of the next page.
 */
class LoginResponse extends FortifyLoginResponse
{
    public function toResponse($request): Response
    {
        $response = parent::toResponse($request);

        if ($response instanceof RedirectResponse && $request->user() !== null) {
            $response->with('entrance', str($request->user()->name)->before(' ')->toString());
        }

        return $response;
    }
}
