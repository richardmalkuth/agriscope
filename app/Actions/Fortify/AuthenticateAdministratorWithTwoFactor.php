<?php

namespace App\Actions\Fortify;

use App\Models\User;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;

class AuthenticateAdministratorWithTwoFactor extends RedirectIfTwoFactorAuthenticatable
{
    public function handle($request, $next)
    {
        $user = $this->validateCredentials($request);
        $administrator = config('fortify.two_factor_enabled') && $user instanceof User && $user->requiresAdministratorTwoFactor();
        if ($administrator) {
            $request->merge(['remember' => false]);
            if ($user->hasEnabledTwoFactorAuthentication()) {
                return $this->twoFactorChallengeResponse($request, $user);
            }
        }

        $this->guard->login($user, $request->boolean('remember'));

        return $next($request);
    }
}
