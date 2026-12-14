<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Support\EmailConfirmation;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /**
     * High enough for a whole classroom signing up behind one school IP.
     */
    private const MAX_REGISTRATIONS_PER_MINUTE = 60;

    /**
     * Validate and create a newly registered user. With the e-mail confirmation off, the account is born confirmed:
     * it enters right away, no e-mail is sent, and it keeps entering if the confirmation is turned on later.
     *
     * @param  array<string, string>  $input
     *
     * @throws ValidationException
     */
    public function create(array $input): User
    {
        $throttleKey = 'register:'.request()->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_REGISTRATIONS_PER_MINUTE)) {
            throw ValidationException::withMessages(['email' => 'Muitos cadastros nesta rede. Aguarde um minuto.']);
        }

        RateLimiter::hit($throttleKey);

        Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique(User::class),
            ],
            'password' => $this->passwordRules(),
        ])->validate();

        $user = User::create([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => Hash::make($input['password']),
        ]);

        if (! EmailConfirmation::required()) {
            $user->markEmailAsVerified();
        }

        return $user;
    }
}
