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
 */
class TenantScope
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ($tenantId = $user->tenantId()) !== null) {
            $tenant = Tenant::query()->find($tenantId);

            if ($tenant !== null) {
                app()->instance('currentTenant', $tenant);
                setPermissionsTeamId($tenant->getKey());
            }
        }

        return $next($request);
    }
}
