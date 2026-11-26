<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireSystemAdministrator
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user && $user->isSystemAdministrator(), 403);
        if (! $user->hasEnabledTwoFactorAuthentication()) {
            return to_route('security.edit');
        }

        return $next($request);
    }
}
