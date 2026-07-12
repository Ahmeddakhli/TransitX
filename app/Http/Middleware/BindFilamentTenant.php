<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Modules\Organization\Models\Tenant;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bridges Filament's panel tenant into the application tenant context so
 * the TenantOwnedScope and spatie/permission team resolution apply inside
 * the company panel exactly as they do on the API.
 */
class BindFilamentTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = Filament::getTenant();

        if ($tenant instanceof Tenant) {
            app()->instance('currentTenant', $tenant);
            setPermissionsTeamId($tenant->getKey());
        }

        return $next($request);
    }
}
