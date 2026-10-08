<?php

declare(strict_types=1);

namespace Modules\Booking\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Modules\Booking\Models\Booking;
use Modules\Fleet\Models\Driver;
use Modules\Identity\Enums\RoleName;
use Modules\Operations\Models\Trip;
use Modules\Organization\Models\Employee;
use Spatie\Permission\PermissionRegistrar;

/**
 * The one answer to "may this person see, or publish, live positions on this
 * trip?".
 *
 * ## Why this class exists
 *
 * Live location used to be reachable in two ways that disagreed with each
 * other. The Reverb channel `trips.{tripId}` asked the right question — are you
 * the assigned driver, or a passenger holding a booking on this trip? — while
 * `GET /api/v1/trips/{tripId}/locations` asked nothing at all. The REST route
 * group carried only `api` and `throttle:api`, so anyone holding a trip id
 * could read the driver's live GPS and the position and display name of every
 * passenger sharing on that trip, and could POST a fabricated passenger into
 * the list. Two transports over the same data, one of them unauthenticated,
 * makes the authenticated one decorative.
 *
 * Having two implementations of one rule was the underlying defect, not just
 * the missing check. So there is now exactly one, and every caller —
 * the REST controller, the Livewire tracking page, the broadcast channel —
 * routes through it.
 *
 * ## The rule
 *
 *     authenticated
 *       → holds a booking (as passenger) on THIS trip, in a status that means
 *         they are actually travelling
 *       → that booking is in the same tenant as the trip
 *     … or is the driver assigned to this trip.
 *
 * ## What is deliberately not trusted
 *
 * Nothing that identifies the caller comes from the request. Not `user_id`,
 * not `passenger_id`, not `booking_id`, not `tenant_id`, not `driver_id`. The
 * user arrives from the session or token; everything else is derived from the
 * database by relationship. A caller can choose *which trip* they ask about and
 * nothing else, and that choice is exactly what is being authorised.
 */
class TripLocationAccess
{
    /**
     * Booking states in which a passenger may watch the bus.
     *
     * `pending` is excluded on purpose: a pay-later booking that has not been
     * settled is cancelled automatically when it expires, and until then it is
     * a claim on a seat rather than a journey. Including it would let anyone
     * create an unpaid booking on any trip and use it as a tracking key.
     *
     * `completed` is included because the page stays reachable for a while
     * after arrival, and the cache has a 60-second TTL anyway, so there is
     * nothing left to read shortly afterwards.
     *
     * @var list<string>
     */
    public const TRAVELLING_STATUSES = ['confirmed', 'boarded', 'completed'];

    /**
     * Roles that run trips and may therefore watch one.
     *
     * Dispatchers already see live driver positions on the Live Operations
     * page, and a company admin or branch manager overseeing a service has the
     * same need. Accountants are absent: reconciling takings is not a reason to
     * watch where a bus is.
     *
     * @var list<RoleName>
     */
    public const OPERATIONAL_ROLES = [
        RoleName::CompanyAdmin,
        RoleName::BranchManager,
        RoleName::Dispatcher,
    ];

    /**
     * May this user read live positions for this trip?
     *
     * Four ways to qualify, and every one of them is a *relationship to this
     * trip* rather than possession of its id:
     *
     *   - the driver assigned to it;
     *   - a passenger holding a travelling booking on it;
     *   - operational staff of the operator that runs it;
     *   - a platform administrator.
     *
     * The last two are not a loosening of the rule so much as a statement of
     * who was always entitled: a dispatcher watching a service they are running
     * is the ordinary case, and they can already see the same positions on the
     * Live Operations page. What is excluded is what matters — a signed-in
     * stranger, a passenger on a different trip, and staff of a different
     * operator all get nothing.
     */
    public function canView(?User $user, string $tripId): bool
    {
        if (! $user instanceof User) {
            return false;
        }

        if (! $this->looksLikeTripId($tripId)) {
            return false;
        }

        if ($user->is_platform_admin) {
            // Still requires the trip to exist, so a platform admin cannot use
            // this endpoint to probe which ids are real either.
            return $this->trip($tripId) !== null;
        }

        return $this->isAssignedDriver($user, $tripId)
            || $this->bookingFor($user, $tripId) !== null
            || $this->isOperatorOf($user, $tripId);
    }

    /**
     * The live positions this user may see. Call only after canView().
     *
     * The driver and staff see every sharing passenger, because the driver
     * needs to know who is waiting where. A passenger sees the bus and their
     * own entry, never another passenger's name or live position: holding a
     * ticket on the same bus is not a reason to watch a stranger's location.
     *
     * @return array{driver: array<string, mixed>|null, passengers: array<int, array<string, mixed>>}
     */
    public function visibleLocations(?User $user, string $tripId): array
    {
        if (! $user instanceof User) {
            return ['driver' => null, 'passengers' => []];
        }

        $locations = app(TripLocationService::class)->getTripLocations($tripId);

        if ($user->is_platform_admin
            || $this->isAssignedDriver($user, $tripId)
            || $this->isOperatorOf($user, $tripId)) {
            return $locations;
        }

        $booking = $this->bookingFor($user, $tripId);
        $own = $booking !== null ? (string) ($booking->reference_number ?? $booking->getKey()) : null;

        $locations['passengers'] = array_values(array_filter(
            $locations['passengers'],
            fn (array $entry): bool => $own !== null && ($entry['booking_reference'] ?? null) === $own,
        ));

        return $locations;
    }

    /**
     * Is this user operational staff of the operator that runs this trip?
     *
     * Both halves are required and neither is sufficient. The role says what
     * kind of work they do; the employee record says which operator they do it
     * for. A dispatcher at one company holding a role named "Dispatcher" is
     * still a stranger to another company's buses.
     *
     * Roles are stored in spatie's teams mode keyed on tenant, so the team must
     * be bound to the trip's tenant before the role is read — otherwise the
     * lookup silently answers for whichever tenant happened to be bound, which
     * for a passenger session is none at all.
     */
    public function isOperatorOf(?User $user, string $tripId): bool
    {
        if (! $user instanceof User) {
            return false;
        }

        $trip = $this->trip($tripId);

        if ($trip === null) {
            return false;
        }

        $employedHere = Employee::query()
            ->withoutGlobalScopes()
            ->where('user_id', $user->getKey())
            ->where('tenant_id', $trip->tenant_id)
            ->exists();

        if (! $employedHere) {
            return false;
        }

        $registrar = app(PermissionRegistrar::class);
        $previousTeam = $registrar->getPermissionsTeamId();

        try {
            $registrar->setPermissionsTeamId($trip->tenant_id);
            $user->unsetRelation('roles');

            return $user->hasAnyPanelRole(self::OPERATIONAL_ROLES);
        } finally {
            // Restored so binding a team here cannot change how a later
            // authorisation check in the same request resolves.
            $registrar->setPermissionsTeamId($previousTeam);
            $user->unsetRelation('roles');
        }
    }

    /**
     * May this user publish their OWN position as a passenger on this trip?
     *
     * Same rule as viewing. A person who may not watch the bus has no standing
     * to put themselves on its map either, and the driver publishes through a
     * separate path that checks assignment rather than booking.
     */
    public function canShareAsPassenger(?User $user, string $tripId): bool
    {
        if (! $user instanceof User) {
            return false;
        }

        return $this->bookingFor($user, $tripId) !== null;
    }

    /**
     * The caller's own booking on this trip, or null.
     *
     * Returned rather than merely tested so callers can key a shared position
     * on the booking reference without taking one from the request body — the
     * previous endpoint accepted `booking_reference` from the caller, which is
     * how a stranger could overwrite or remove another person's entry.
     *
     * Global scopes are dropped and the tenant compared explicitly. A passenger
     * is not an Employee, so no tenant is bound on their session and
     * `TenantOwnedScope` is inert for them — relying on it here would be
     * relying on a scope that is not applied. The booking's own `tenant_id`
     * must equal the trip's, which is what actually prevents a booking in one
     * operator from authorising a look at another operator's bus.
     */
    public function bookingFor(?User $user, string $tripId): ?Booking
    {
        if (! $user instanceof User || ! $this->looksLikeTripId($tripId)) {
            return null;
        }

        $trip = $this->trip($tripId);

        if ($trip === null) {
            return null;
        }

        /** @var Booking|null $booking */
        $booking = Booking::query()
            ->withoutGlobalScopes()
            ->where('trip_id', $trip->id)
            ->where('tenant_id', $trip->tenant_id)
            ->whereIn('status', self::TRAVELLING_STATUSES)
            ->whereHas(
                'passenger',
                fn (Builder $query): Builder => $query
                    ->withoutGlobalScopes()
                    ->where('user_id', $user->getKey())
                    ->where('tenant_id', $trip->tenant_id),
            )
            ->first();

        return $booking;
    }

    /**
     * Is this user the driver assigned to this trip?
     *
     * Drivers reach the console from a session with no bound tenant, so the
     * driver's own `tenant_id` is compared against the trip's rather than
     * leaning on the global scope. The `driver_id` match is what authorises;
     * it cannot cross tenants, because a driver is only ever assigned to trips
     * belonging to their own operator.
     */
    public function isAssignedDriver(?User $user, string $tripId): bool
    {
        if (! $user instanceof User || ! $this->looksLikeTripId($tripId)) {
            return false;
        }

        /** @var Driver|null $driver */
        $driver = Driver::query()
            ->withoutGlobalScopes()
            ->where('user_id', $user->getKey())
            ->first();

        if ($driver === null) {
            return false;
        }

        return Trip::query()
            ->withoutGlobalScopes()
            ->whereKey($tripId)
            ->where('tenant_id', $driver->tenant_id)
            ->where('driver_id', $driver->getKey())
            ->exists();
    }

    /**
     * The trip, ignoring tenant scope.
     *
     * Looked up without scope on purpose: the tenant comparison happens
     * explicitly above, against the trip's own tenant. Doing it here instead
     * would make "trip in another tenant" indistinguishable from "no such
     * trip", which is the right *response* but the wrong place to decide it.
     */
    public function trip(string $tripId): ?Trip
    {
        if (! $this->looksLikeTripId($tripId)) {
            return null;
        }

        /** @var Trip|null $trip */
        $trip = Trip::query()->withoutGlobalScopes()->find($tripId);

        return $trip;
    }

    /**
     * Whether the value could be a trip id at all.
     *
     * `trips.id` is a real PostgreSQL `uuid` column. Comparing it to arbitrary
     * text raises SQLSTATE 22P02 and surfaces as HTTP 500 — which both leaks
     * that the input reached a query and turns a malformed id into an error
     * instead of a refusal. SQLite stores uuid as TEXT and returns nothing
     * quietly, so this only ever failed in production. The same trap cost the
     * ticket lookup a 500 on every ordinary reference.
     */
    private function looksLikeTripId(string $tripId): bool
    {
        return Str::isUuid($tripId);
    }
}
