<?php

declare(strict_types=1);

namespace App\Jobs\Middleware;

use Closure;
use Modules\Organization\Models\Tenant;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;

/**
 * Restores tenant context around a queued job.
 *
 * ## Why this exists
 *
 * An HTTP request binds the tenant twice — `app('currentTenant')` for
 * `TenantOwnedScope`, and spatie's team id for role lookups — in
 * {@see \App\Http\Middleware\TenantScope} and
 * {@see \App\Http\Middleware\BindFilamentTenant}. A queue worker runs none of
 * that: it unserialises a payload and calls `handle()`. So `TenantOwnedScope`,
 * which returns early when nothing is bound, leaves every query unscoped, and
 * a role check answers for whichever team was last bound in that worker
 * process.
 *
 * ## The identity contract
 *
 * The tenant comes from the **serialised payload** and nowhere else. Not
 * `auth()`, not `request()`, not `session()`, and deliberately not from
 * whatever `currentTenant` happened to hold when the job was dispatched —
 * a worker may run this job minutes later, in a different process, after any
 * number of other tenants' jobs.
 *
 * ## Fail closed
 *
 * A job that declares itself tenant-aware and names a tenant that does not
 * exist is a bug or an attack, never a reason to guess. There is no fallback
 * to a shared scope, a platform tenant, the first tenant, or the caller. The
 * job throws and the queue records the failure with the offending id.
 *
 * ## Why cleanup is in a finally
 *
 * A worker process is reused across tenants. If a Tenant A job throws and
 * leaves A bound, the next job — Tenant B's — runs its queries scoped to A.
 * That is a cross-tenant read, produced by an unrelated failure. Both
 * bindings are therefore restored to whatever they were before this job ran,
 * on every path out.
 */
class SetTenantContext
{
    public function __construct(private readonly string $tenantId)
    {
    }

    public function handle(object $job, Closure $next): mixed
    {
        $tenant = Tenant::query()->find($this->tenantId);

        if ($tenant === null) {
            throw new RuntimeException(sprintf(
                '%s is tenant-aware but tenant [%s] does not exist; refusing to run without tenant context.',
                $job::class,
                $this->tenantId,
            ));
        }

        /*
         * Captured rather than assumed empty. In a worker they are normally
         * unset, but this middleware is also reachable from a synchronous
         * dispatch inside an HTTP request that already has a tenant bound,
         * and clobbering that on the way out would be its own bug.
         */
        $bound = app()->bound('currentTenant') ? app('currentTenant') : null;
        $previousTenant = $bound instanceof Tenant ? $bound : null;
        $previousTeam = app(PermissionRegistrar::class)->getPermissionsTeamId();

        app()->instance('currentTenant', $tenant);
        setPermissionsTeamId($tenant->getKey());

        try {
            return $next($job);
        } finally {
            if ($previousTenant instanceof Tenant) {
                app()->instance('currentTenant', $previousTenant);
            } else {
                // Nothing was bound, or something that is not a Tenant was.
                // Forgetting is the safer restore: putting a non-Tenant back
                // would hand the next caller a binding TenantOwnedScope
                // cannot use.
                app()->forgetInstance('currentTenant');
            }

            setPermissionsTeamId($previousTeam);
        }
    }
}
