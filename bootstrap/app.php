<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use MongoDB\Driver\Exception\ConnectionException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Register custom middleware
        $middleware->alias([
            'api.verified' => \App\Http\Middleware\EnsureEmailIsVerifiedForApi::class,
        ]);
        
        // Apply middleware to API routes - using native Sanctum
        $middleware->group('api', [
            \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class,
            \Illuminate\Routing\Middleware\ThrottleRequests::class.':api',
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (ConnectionException $exception, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'The book catalog is temporarily unavailable.'], 503);
            }
        });

        $exceptions->reportable(function (\Throwable $e) {
            // Log authentication errors
            if ($e instanceof \Illuminate\Auth\AuthenticationException) {
                \Illuminate\Support\Facades\Log::error('Authentication error: ' . $e->getMessage());
            }
        });
    })->create();
