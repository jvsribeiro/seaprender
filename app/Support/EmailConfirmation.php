<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Whether a new account has to click the link in the e-mail before entering. The administration turns it on or off;
 * it starts on.
 */
class EmailConfirmation
{
    public const SETTING = 'email_confirmation';

    public static function required(): bool
    {
        return (bool) (Setting::query()->firstWhere('key', self::SETTING)?->value ?? true);
    }
}
