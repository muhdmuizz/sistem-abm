<?php

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Validation\ValidationException;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->respond(function ($response, $exception, $request) {
            if ($response->getStatusCode() === 403 && $request->user() && $request->route()?->getName()) {
                app(\App\Services\PeristiwaKeselamatan::class)->percubaan($request, 'access_denied');
            } elseif ($response->getStatusCode() === 429 && $request->routeIs('google.redirect', 'google.callback')) {
                app(\App\Services\PeristiwaKeselamatan::class)->percubaan($request, 'oauth_throttled');
            }
            return $response;
        });
        $exceptions->map(QueryException::class, function (QueryException $exception) {
            if ($exception->getCode() === '23514' && str_contains($exception->getMessage(), 'Rujukan organisasi tidak aktif untuk pilihan baharu.')) {
                return ValidationException::withMessages([
                    'rujukan' => 'Rujukan organisasi ini tidak aktif. Pilih rujukan aktif sebelum menyimpan.',
                ]);
            }

            return $exception;
        });
    })->create();
