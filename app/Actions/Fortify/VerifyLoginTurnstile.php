<?php

namespace App\Actions\Fortify;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\LoginResponse;
use Symfony\Component\HttpFoundation\Response;

class VerifyLoginTurnstile
{
    private const SITEVERIFY = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    private const TEST_SECRETS = [
        '1x0000000000000000000000000000000AA',
        '2x0000000000000000000000000000000AA',
        '3x0000000000000000000000000000000AA',
    ];

    /** @param Closure(Request): (LoginResponse|Response) $next */
    public function handle(Request $request, Closure $next): LoginResponse|Response
    {
        if (! config('services.turnstile.enabled')) {
            return $next($request);
        }

        $secret = config('services.turnstile.secret_key');
        $hostname = config('services.turnstile.hostname') ?: parse_url((string) config('app.url'), PHP_URL_HOST);
        $siteKey = config('services.turnstile.site_key');
        $testingKey = in_array($secret, self::TEST_SECRETS, true);
        if (! is_string($secret) || $secret === '' || ! is_string($siteKey) || $siteKey === ''
            || ! is_string($hostname) || $hostname === '' || ($testingKey && config('app.env') === 'production')) {
            $this->unavailable();
        }

        $token = $request->validate([
            'turnstile_token' => ['required', 'string', 'max:2048'],
        ], ['turnstile_token.required' => 'Complete the security check before signing in.'])['turnstile_token'];

        try {
            $result = Http::asForm()->acceptJson()->connectTimeout(2)->timeout(5)
                ->post(self::SITEVERIFY, ['secret' => $secret, 'response' => $token]);
        } catch (ConnectionException) {
            $this->unavailable();
        }

        if (! $result->successful() || ! is_bool($result->json('success'))) {
            $this->unavailable();
        }
        if ($result->json('success') !== true || (! $testingKey
            && ($result->json('action') !== 'login' || $result->json('hostname') !== $hostname))) {
            throw ValidationException::withMessages(['turnstile_token' => 'The security check failed or expired. Try again.']);
        }

        return $next($request);
    }

    private function unavailable(): never
    {
        throw ValidationException::withMessages(['turnstile_token' => 'The sign-in security check is temporarily unavailable. Try again shortly.']);
    }
}
