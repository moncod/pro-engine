<?php

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        $middleware->append(AssignRequestId::class);
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->respond(function ($response, Throwable $exception, Request $request) {
            if (! $request->is('api/*') || $response->getStatusCode() < 400) {
                return $response;
            }

            $payload = json_decode((string) $response->getContent(), true);
            $message = is_array($payload) && isset($payload['message'])
                ? (string) $payload['message']
                : 'The request could not be completed.';

            return response()->json([
                'error' => [
                    'code' => match ($response->getStatusCode()) {
                        401 => 'unauthenticated',
                        403 => 'forbidden',
                        404 => 'not_found',
                        422 => 'validation_failed',
                        default => 'request_failed',
                    },
                    'message' => $message,
                    'details' => is_array($payload) ? ($payload['errors'] ?? null) : null,
                    'request_id' => $request->attributes->get('request_id'),
                ],
            ], $response->getStatusCode(), ['X-Request-ID' => (string) $request->attributes->get('request_id')]);
        });
    })->create();
