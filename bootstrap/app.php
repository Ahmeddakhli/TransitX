<?php

declare(strict_types=1);

use App\Exceptions\DomainException;
use App\Http\Middleware\EnsureTenantIsOperational;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\TenantScope;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
        then: function (): void {
            // REST API v1 — one route file per module in routes/api/v1/.
            Route::middleware(['api', 'throttle:api'])
                ->prefix('api/v1')
                ->name('api.v1.')
                ->group(function (): void {
                    foreach (glob(base_path('routes/api/v1/*.php')) ?: [] as $routeFile) {
                        require $routeFile;
                    }
                });
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Global rather than on the web group: the Filament panels build their
        // own middleware stacks, and API responses are rendered in browsers
        // often enough (a copied URL, an error page) to want nosniff too.
        $middleware->append(SecurityHeaders::class);

        $middleware->alias([
            'tenant.scope' => TenantScope::class,
            'tenant.operational' => EnsureTenantIsOperational::class,
            'set.locale' => SetLocale::class,
        ]);

        $middleware->redirectGuestsTo(fn () => route('website.login', ['locale' => app()->getLocale()]));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*') || $request->expectsJson()
        );

        $exceptions->render(function (DomainException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'data' => null,
                    'message' => $e->getMessage(),
                ], $e->status());
            }
        });

        // Cross-tenant and missing resources are indistinguishable: both 404.
        $exceptions->render(function (ModelNotFoundException|NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'data' => null,
                    'message' => 'Resource not found.',
                ], 404);
            }
        });
    })->create();
