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
        // A ChatGPT-engedélyezés (/oauth/authorize) belépés nélkül az irodai belépőoldalra visz,
        // onnan (2FA után) vissza az engedélyezéshez.
        $middleware->redirectGuestsTo(fn () => route('filament.iroda.auth.login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api', 'api/*', 'mcp', 'oauth/register', 'oauth/token') || $request->expectsJson(),
        );
    })->create();
