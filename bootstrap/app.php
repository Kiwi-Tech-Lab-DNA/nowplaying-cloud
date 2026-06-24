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
        // API-only service: there is no `login` route. The default builder
        // points guest redirects at `route('login')`, which 500s an
        // unauthenticated request from boards that don't send `Accept: json`.
        // Drop the redirect so the AuthenticationException renders as 401 JSON.
        $middleware->redirectGuestsTo(null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // The ESP32 boards may not send `Accept: application/json`; render all
        // api/* exceptions (incl. the 401 above) as JSON regardless.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
    })->create();
