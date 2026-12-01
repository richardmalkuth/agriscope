<?php

namespace App\Actions;

use App\Models\User;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;

final readonly class VerifySensitiveActionCode
{
    public function __construct(private TwoFactorAuthenticationProvider $provider) {}

    public function allows(User $user, mixed $code): bool
    {
        if (! $user->hasEnabledTwoFactorAuthentication()) {
            return true;
        }

        return is_string($code) && preg_match('/^[0-9]{6}$/D', $code) === 1
            && $this->provider->verify(Fortify::currentEncrypter()->decrypt($user->two_factor_secret), $code);
    }
}
