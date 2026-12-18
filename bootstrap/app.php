<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LimitPublicAccountRequests;
use App\Http\Middleware\RequireAdministratorTwoFactor;
use App\Http\Middleware\ResolveActiveOrganization;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->web(append: [
            ResolveActiveOrganization::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            LimitPublicAccountRequests::class,
            RequireAdministratorTwoFactor::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['authenticator_code', 'turnstile_token']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->routeIs('inspection-upload.preview')
                || $request->is('api/*')
                || $request->expectsJson(),
        );
    })->create();
