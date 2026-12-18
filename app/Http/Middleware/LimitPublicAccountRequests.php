<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class LimitPublicAccountRequests
{
    public const DEVICE_COOKIE = 'registration_device';

    public function handle(Request $request, Closure $next): Response
    {
        $device = $request->cookie(self::DEVICE_COOKIE);
        if ($request->routeIs('register') && (! is_string($device) || ! Str::isUuid($device))) {
            $response = $next($request);
            $response->headers->setCookie(cookie(self::DEVICE_COOKIE, (string) Str::uuid(), 43200, secure: $request->isSecure(), sameSite: 'lax'));

            return $response;
        }

        if ($request->routeIs('register.store')) {
            $key = 'registration-ip:'.hash('sha256', (string) $request->ip());
            if (! RateLimiter::attempt($key, 10, fn (): bool => true, 3600)) {
                throw ValidationException::withMessages(['email' => 'Too many registration attempts. Try again later.']);
            }
        }

        if ($request->routeIs('password.email')) {
            $email = $request->input('email');
            if (is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
                $key = 'password-reset-request:'.hash('sha256', Str::lower($email));
                if (! Cache::add($key, true, now()->addDay())) {
                    throw ValidationException::withMessages(['email' => 'A password reset can be requested for this address once every 24 hours.']);
                }
            }
        }

        return $next($request);
    }
}
