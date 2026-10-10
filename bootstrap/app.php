<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Prod sits behind Traefik (TLS terminates there): trust X-Forwarded-* so URLs,
        // redirects and secure cookies come out https.
        $middleware->trustProxies(at: '*');

        // Boards hit api/* and don't send `Accept: json` — return null so guests
        // render as 401 JSON instead of redirecting at a non-JSON board. The web
        // dashboard (auth-guarded) DOES have a login page, so send its guests there.
        $middleware->redirectGuestsTo(
            fn (Request $request) => $request->is('api/*') ? null : route('login')
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // The ESP32 boards may not send `Accept: application/json`; render all
        // api/* exceptions (incl. the 401 above) as JSON regardless. Also honor a
        // real `Accept: json` so the dashboard's XHR poll gets a 401 (and redirects
        // itself to /login) instead of the login HTML — while browser page loads
        // (Accept: text/html) still take the redirect.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
