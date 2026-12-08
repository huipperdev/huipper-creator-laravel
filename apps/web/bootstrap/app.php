<?php

use App\Http\Middleware\EnsureActiveAccountState;
use App\Http\Middleware\EnsureStaffCapability;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHardeningHeadersMiddleware;
use App\Http\Middleware\VerifyMobileClientKey;
use App\Support\Api\ApiResponse;
use App\Support\Idempotency\IdempotencyMiddleware;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
        then: function (): void {
            Route::middleware('api')
                ->prefix('api/v1')
                ->name('api.v1.')
                ->group(base_path('routes/api_v1.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            SecurityHardeningHeadersMiddleware::class,
            EnsureActiveAccountState::class,
            HandleInertiaRequests::class,
        ]);

        $middleware->api(append: [
            SecurityHardeningHeadersMiddleware::class,
            EnsureActiveAccountState::class,
        ]);

        $middleware->alias([
            'staff' => EnsureStaffCapability::class,
            'mobile.client' => VerifyMobileClientKey::class,
            'idempotent' => IdempotencyMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/*')) {
                return ApiResponse::error(
                    code: 'INVALID_INPUT',
                    message: $e->getMessage(),
                    status: 422,
                    retryable: false,
                    fields: $e->errors(),
                );
            }

            return null;
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return ApiResponse::error(
                    code: 'UNAUTHENTICATED',
                    message: 'Authentication is required to access this resource.',
                    status: 401,
                    retryable: false,
                );
            }

            return null;
        });

        $exceptions->render(function (AuthorizationException|AccessDeniedHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return ApiResponse::error(
                    code: 'FORBIDDEN',
                    message: $e->getMessage() !== '' ? $e->getMessage() : 'You do not have permission to perform this action.',
                    status: 403,
                    retryable: false,
                );
            }

            return null;
        });

        $exceptions->render(function (ModelNotFoundException|NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return ApiResponse::error(
                    code: 'UNAVAILABLE',
                    message: 'The requested resource is unavailable.',
                    status: 404,
                    retryable: false,
                );
            }

            return null;
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if ($request->is('api/*')) {
                return ApiResponse::error(
                    code: 'RATE_LIMITED',
                    message: 'Too many attempts. Please wait before retrying.',
                    status: 429,
                    retryable: true,
                );
            }

            return null;
        });
    })->create();
