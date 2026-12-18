<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RequireAdministratorTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('fortify.two_factor_enabled')) {
            abort_if($request->routeIs('two-factor.*'), 404);

            return $next($request);
        }

        $user = $request->user();
        if (config('app.env') !== 'production' || $user === null || ! $user->requiresAdministratorTwoFactor() || $request->routeIs('logout', 'verification.*')) {
            return $next($request);
        }

        if (! $user->hasVerifiedEmail()) {
            return to_route('verification.notice');
        }

        abort_if($request->routeIs('two-factor.disable'), 403, 'Administrator accounts require two-factor authentication.');
        if (! $user->hasEnabledTwoFactorAuthentication()) {
            if ($request->routeIs('security.edit', 'password.confirm*', 'two-factor.enable', 'two-factor.confirm', 'two-factor.qr-code', 'two-factor.secret-key')) {
                return $next($request);
            }

            return to_route('security.edit');
        }

        if ($request->session()->get('administrator_two_factor_user') !== $user->id) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return to_route('login')->with('status', 'Sign in again and enter a code from your authenticator to continue.');
        }

        return $next($request);
    }
}
