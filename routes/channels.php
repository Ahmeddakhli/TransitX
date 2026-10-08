<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;
use Modules\Booking\Services\TripLocationAccess;

Broadcast::channel('App.Models.User.{id}', function (User $user, string $id): bool {
    return (string) $user->getKey() === $id;
});

/*
|--------------------------------------------------------------------------
| Tenant channel — private-tenant.{tenantId}
|--------------------------------------------------------------------------
|
| Carries OpsDashboardUpdated, which drives the Live Operations board.
|
| The rule used to be `$user->tenantId() === $tenantId`. User::tenantId()
| resolves through employee, then passenger, then driver — so it answers with a
| tenant id for a *passenger* too, and any passenger who had ever booked with
| an operator could subscribe to that operator's dispatch channel. Ops activity
| is not passenger-facing data, and the ops board is already restricted to
| operational roles by OperationsDashboard::canAccess().
|
| Subscription now asks the same question the page does. `isOperatorOf` needs a
| trip to resolve a tenant, so the tenant is compared directly here and the
| role check is the one the panel uses.
|
*/

Broadcast::channel('tenant.{tenantId}', function (User $user, string $tenantId): bool {
    if ($user->is_platform_admin) {
        return true;
    }

    // Employment is what ties a person to an operator; the role says what they
    // do there. Both are required, as they are everywhere else in this system.
    $employedHere = \Modules\Organization\Models\Employee::query()
        ->withoutGlobalScopes()
        ->where('user_id', $user->getKey())
        ->where('tenant_id', $tenantId)
        ->exists();

    if (! $employedHere) {
        return false;
    }

    $registrar = app(\Spatie\Permission\PermissionRegistrar::class);
    $previousTeam = $registrar->getPermissionsTeamId();

    try {
        // Roles are stored in spatie's teams mode keyed on tenant, so the team
        // has to be bound before the role is read or the lookup answers for
        // whichever tenant happened to be bound — none, on a broadcast auth
        // request.
        $registrar->setPermissionsTeamId($tenantId);
        $user->unsetRelation('roles');

        return $user->hasAnyPanelRole(TripLocationAccess::OPERATIONAL_ROLES);
    } finally {
        $registrar->setPermissionsTeamId($previousTeam);
        $user->unsetRelation('roles');
    }
});

/*
|--------------------------------------------------------------------------
| Trip channel — private-trips.{tripId}
|--------------------------------------------------------------------------
|
| Carries TripLocationUpdated: the live position of a bus.
|
| This used to hold its own copy of the authorisation rule, and the copy had
| drifted from the one every other transport uses. TripLocationAccess was
| created precisely to stop live location being reachable through two paths
| that disagreed, and its own docblock claims the broadcast channel routes
| through it — it did not. The REST controller and the Livewire tracking page
| were migrated; this file was missed, which matters more than it looks,
| because this is the gate that opens the moment an Echo client exists.
|
| Three concrete differences the duplicate had:
|
|   1. No uuid guard. `trips.id` is a real PostgreSQL uuid column, so a
|      non-uuid channel name reached the query as text and raised SQLSTATE
|      22P02 — an HTTP 500 from the broadcasting auth endpoint rather than a
|      refusal. SQLite returns nothing quietly, so it would only ever have
|      failed in production.
|   2. No operational staff and no platform admin. A dispatcher could read a
|      position over REST and be refused the same position over WebSocket,
|      which is the inconsistency this class exists to prevent.
|   3. Tenant compared implicitly. The trip id anchors the tenant in practice,
|      but relying on that rather than on TenantOwnedScope — which is inert for
|      a passenger session, since no tenant is bound — was luck rather than a
|      rule.
|
| One further change. The old callback returned `['id' => ..., 'type' =>
| 'driver'|'passenger']`, which reads as a payload the browser can use to tell
| a driver console from a passenger view. It is not: for a channel whose name
| begins with `private-`, PusherBroadcaster::validAuthenticationResponse
| returns only the auth signature, and the array is discarded. `channel_data`
| reaches the client on *presence* channels alone. So the discriminator never
| arrived anywhere, while costing an extra isAssignedDriver() query on every
| subscription. A boolean says exactly what a private channel can express.
|
| If a presence channel is ever wanted here — to show who else is watching —
| that is a deliberate change of channel type, and the payload comes back with
| it.
|
*/

Broadcast::channel('trips.{tripId}', function (User $user, string $tripId): bool {
    return app(TripLocationAccess::class)->canView($user, $tripId);
});
