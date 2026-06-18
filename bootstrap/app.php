<?php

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
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;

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
            \App\Exceptions\Billing\NoActiveSubscriptionException::class,
            \App\Exceptions\Billing\OrganizationSuspendedException::class,
            \App\Exceptions\Billing\PlanArchivedException::class,
        ]);

        $exceptions->render(function (\App\Exceptions\Billing\NoActiveSubscriptionException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        });

        $exceptions->render(function (\App\Exceptions\Billing\OrganizationSuspendedException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        });

        $exceptions->render(function (\App\Exceptions\Billing\PlanArchivedException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        });
    })->create();
