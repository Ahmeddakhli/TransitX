<?php

declare(strict_types=1);

namespace App\Jobs\Concerns;

use App\Jobs\Middleware\SetTenantContext;

/**
 * Opt in to tenant context for a queued job.
 *
 * ## Why opt-in rather than global
 *
 * Applying tenant context to every queued class would be the wrong default
 * here, and not for style reasons. Several jobs in this codebase query
 * tenant-owned models by primary key — `Booking::find($event->bookingId)`,
 * `Trip::query()->find($event->tripId)`, `Webhook::query()->find($id)` — and
 * are correct today *because* `TenantOwnedScope` is inert on the queue. Bind a
 * tenant around those and the lookup starts filtering; bind the wrong one and
 * it returns null and the job silently does nothing.
 *
 * Two other jobs — `HoldExpiryJob` and `CancelExpiredPayLaterJob` — are
 * scheduled platform-wide sweeps registered in `routes/console.php`. Giving
 * them a tenant would quietly convert a sweep over every operator into a
 * sweep over one, and the symptom would be seat holds that never expire for
 * everybody else.
 *
 * So a job says for itself that it needs a tenant, and says which one.
 *
 * ## The contract
 *
 * Implement {@see queueTenantId()} and return the tenant id **carried in the
 * job's own payload** — a constructor property, or a property of the event a
 * listener received. Never `auth()`, `request()`, `session()`, or the ambient
 * `currentTenant`: the worker has none of the first three, and the fourth is
 * whatever the previous job left behind.
 */
trait TenantAware
{
    /**
     * The tenant this job runs as. Must come from the serialised payload.
     */
    abstract public function queueTenantId(): string;

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [new SetTenantContext($this->queueTenantId())];
    }
}
