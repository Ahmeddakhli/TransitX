<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Organization\Models\Tenant;
use Symfony\Component\HttpFoundation\Response;

/**
 * Binds the authenticated user's tenant into the container so the
 * TenantOwnedScope global scope can constrain every query.
 *
 * An authenticated user who resolves no tenant is refused. Letting them
 * through would leave nothing bound, TenantOwnedScope would become a no-op,
 * and every query on the route would answer across all tenants.
 */
class TenantScope
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        $tenantId = $user->tenantId();
        $tenant = $tenantId !== null ? Tenant::query()->find($tenantId) : null;

        if ($tenant === null) {
            return response()->json([
                'success' => false,
                'data' => null,
                'message' => 'This account does not belong to a company.',
            ], 403);
        }

        app()->instance('currentTenant', $tenant);
        setPermissionsTeamId($tenant->getKey());

        return $next($request);
    }
}
