<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })

    ->withExceptions(function (Exceptions $exceptions): void {

        $exceptions->shouldRenderJsonWhen(
            fn ($request, $e) =>
                $request->is('api/*') ||
                $request->expectsJson()
        );

        $exceptions->render(function (
            \Illuminate\Validation\ValidationException $e,
            \Illuminate\Http\Request $request
        ) {
            if ($request->is('api/*')) {
                return \App\Support\ApiResponse::error(
                    'The given data was invalid.',
                    422,
                    $e->errors()
                );
            }
        });
        // Authentication errors: 401
        $exceptions->render(function (
            \Illuminate\Auth\AuthenticationException $e,
            \Illuminate\Http\Request $request
        ) {
            if ($request->is('api/*')) {
                return \App\Support\ApiResponse::error(
                    'Unauthenticated.',
                    401
                );
            }
        });
        // HTTP errors: 403, 404, 405, 429, etc.
        $exceptions->render(function (
            \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e,
            \Illuminate\Http\Request $request
        ) {
            if (!$request->is('api/*')) {
                return null;
            }

            $status = $e->getStatusCode();

            $messages = [
                403 => 'Access denied.',
                404 => 'Resource not found.',
                405 => 'Method not allowed.',
                419 => 'Session expired.',
                429 => 'Too many requests.',
            ];

            $message = $messages[$status]
                ?? ($status >= 500
                    ? 'Internal server error.'
                    : 'Request failed.');

            $response = \App\Support\ApiResponse::error(
                $message,
                $status
            );

            foreach ($e->getHeaders() as $name => $value) {
                $response->headers->set($name, $value);
            }

            return $response;
        });

        // Unexpected errors: 500
        $exceptions->render(function (
            \Throwable $e,
            \Illuminate\Http\Request $request
        ) {
            if ($request->is('api/*')) {
                return \App\Support\ApiResponse::error(
                    'Internal server error.',
                    500
                );
            }
        });
    })->create();
