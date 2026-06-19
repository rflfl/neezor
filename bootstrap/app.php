<?php

use App\Exceptions\Billing\NoActiveSubscriptionException;
use App\Exceptions\Billing\OrganizationSuspendedException;
use App\Exceptions\Billing\PlanArchivedException;
use App\Exceptions\Billing\PlanLimitExceededException;
use App\Http\Middleware\AbsoluteSessionTimeout;
use App\Http\Middleware\EnsureReconsentMiddleware;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::middleware(['web', 'auth', 'super-admin'])
                ->group(function () {
                    Route::prefix('admin')
                        ->name('admin.')
                        ->group(base_path('routes/admin.php'));
                });

            Route::middleware(['api', 'auth', 'super-admin'])
                ->group(function () {
                    Route::prefix('api/admin')
                        ->name('admin.api.')
                        ->group(base_path('routes/api-admin.php'));
                });
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'super-admin' => EnsureSuperAdmin::class,
        ]);

        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            SecurityHeaders::class,
            AbsoluteSessionTimeout::class,
            EnsureReconsentMiddleware::class,
        ]);

        $middleware->api(append: [
            SecurityHeaders::class,
            EnsureReconsentMiddleware::class,
        ]);

        $middleware->api(prepend: [
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            VerifyCsrfToken::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReport([
            NoActiveSubscriptionException::class,
            OrganizationSuspendedException::class,
            PlanArchivedException::class,
            PlanLimitExceededException::class,
        ]);

        $exceptions->render(function (NoActiveSubscriptionException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        });

        $exceptions->render(function (OrganizationSuspendedException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        });

        $exceptions->render(function (PlanArchivedException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        });

        $exceptions->render(function (PlanLimitExceededException $e, Request $request) {
            $payload = [
                'message' => $e->getMessage(),
                'error' => 'plan_limit_exceeded',
                'resource' => $e->resource,
                'limit' => $e->limit,
                'used' => $e->used,
            ];

            if ($request->header('X-Inertia')) {
                return back()
                    ->withErrors(['plan_limit' => $e->getMessage()], 'planLimit')
                    ->withInput()
                    ->with('planLimitPayload', $payload);
            }

            return response()->json($payload, 422);
        });

        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->header('X-Inertia')) {
                return response()->json([
                    'message' => $e->getMessage(),
                    'errors' => $e->errors(),
                ], 422);
            }
        });
    })->create();
