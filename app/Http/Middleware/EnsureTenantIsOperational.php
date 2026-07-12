<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Organization\Models\Tenant;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks operational routes for suspended tenants and expired trials
 * (spec US3 Acceptance 4). Apply after TenantScope on tenant-facing routes.
 */
class EnsureTenantIsOperational
{
    public function handle(Request $request, Closure $next): Response
    {
        if (app()->bound('currentTenant')) {
            /** @var Tenant $tenant */
            $tenant = app('currentTenant');

            if (! $tenant->isOperational()) {
                return response()->json([
                    'success' => false,
                    'data' => null,
                    'message' => 'Your subscription is not active. Please renew to regain access.',
                ], 402);
            }
        }

        return $next($request);
    }
}
