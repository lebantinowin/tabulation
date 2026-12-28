<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Http\Middleware\RoleMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => RoleMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Keep rejected uploads out of the debug renderer, which may copy the entire body.
        $exceptions->render(function (PostTooLargeException $exception, Request $request) {
            return $request->expectsJson()
                ? response()->json(['message' => 'The upload exceeds the server size limit. Choose a smaller file.'], 413)
                : response()->view('errors.413', [], 413);
        });
    })->create();
