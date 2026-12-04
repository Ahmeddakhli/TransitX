<?php

declare(strict_types=1);

use App\Models\User;
use Modules\Booking\Models\Booking;
use Modules\Organization\Models\Employee;

/**
 * Tenant context for users who are not staff.
 *
 * `TenantScope` middleware binds `currentTenant` from `$user->tenantId()`, and
 * `TenantOwnedScope` constrains every query to whatever is bound. When nothing
 * is bound the scope returns early and leaves the query untouched — which is
 * correct for the console and the super-admin panel, and catastrophic for a
 * request that believed it was scoped.
 *
 * `User::tenantId()` read the Employee record only. Its own docblock says "a
 * user is either a Passenger or an Employee; both carry the tenant link", but
 * the passenger branch was never implemented, so every passenger and every
 * driver authenticated on an `auth:sanctum` + `tenant.scope` route with NO
 * tenant bound at all. The middleware ran, found nothing, and let the request
 * through unscoped.
 *
 * The existing isolation tests did not see it because their actors are all
 * staff, and staff do have Employee records.
 */
it('resolves the tenant of a passenger who is not an employee', function (): void {
    $alpha = tenantBookingFixture('alpha');

    expect($alpha['user']->employee()->withoutGlobalScopes()->exists())->toBeFalse()
        ->and($alpha['user']->tenantId())->toBe($alpha['tenant']->id);
});

it('resolves the tenant of a driver who is not an employee', function (): void {
    $alpha = tenantBookingFixture('alpha');

    $driverUser = User::query()->create([
        'name' => 'Driver User',
        'email' => 'driver-user@test.test',
        'password' => bcrypt('password'),
    ]);

    \Modules\Fleet\Models\Driver::query()->create([
        'tenant_id' => $alpha['tenant']->id,
        'branch_id' => $alpha['branch']->id,
        'name' => 'Driver User',
        'phone' => '+201055500011',
        'license_number' => 'LIC-DRIVER-USER',
        'license_expiry' => now()->addYear(),
        'status' => 'active',
        'user_id' => $driverUser->id,
    ]);

    expect($driverUser->tenantId())->toBe($alpha['tenant']->id);
});

it('still prefers the employee record when a user has both', function (): void {
    $alpha = tenantBookingFixture('alpha');
    $beta = tenantBookingFixture('beta');

    // Staff membership is the stronger claim: it is what the panels and the
    // permission team id are keyed on.
    Employee::query()->create([
        'tenant_id' => $beta['tenant']->id,
        'branch_id' => $beta['branch']->id,
        'user_id' => $alpha['user']->id,
        'employee_number' => 'EMP-BOTH-1',
        'position' => 'agent',
        'hired_at' => now()->subYear(),
        'status' => 'active',
    ]);

    expect($alpha['user']->fresh()->tenantId())->toBe($beta['tenant']->id);
});

it('leaves a platform user with no tenant at all', function (): void {
    // Super admins must stay unscoped — that is how the platform panel sees
    // every tenant.
    $admin = User::query()->create([
        'name' => 'Platform Admin',
        'email' => 'platform-admin@test.test',
        'password' => bcrypt('password'),
    ]);

    expect($admin->tenantId())->toBeNull();
});

// ── What the missing context exposed ────────────────────────────────────

it('shows a passenger only their own tenant branches', function (): void {
    $alpha = tenantBookingFixture('alpha');
    tenantBookingFixture('beta');

    $response = $this->actingAs($alpha['user'], 'sanctum')
        ->getJson('/api/v1/branches')
        ->assertOk();

    $branches = $response->json('data.branches');

    expect($branches)->toHaveCount(1, 'a passenger was shown every tenant branches')
        ->and($branches[0]['id'])->toBe($alpha['branch']->id);
});

it('hides another tenant branch from a passenger asking for it by id', function (): void {
    $alpha = tenantBookingFixture('alpha');
    $beta = tenantBookingFixture('beta');

    $this->actingAs($alpha['user'], 'sanctum')
        ->getJson("/api/v1/branches/{$beta['branch']->id}")
        ->assertNotFound();
});

it('refuses a booking on another tenant trip', function (): void {
    // The worst of it. `CreateBookingAction` takes its tenant_id FROM THE TRIP,
    // so the booking was written into the other operator's tenant carrying this
    // passenger's id — consuming their seat inventory, landing in their revenue
    // reports, and debiting a wallet that belongs to neither party's records.
    $alpha = tenantBookingFixture('alpha');
    $beta = tenantBookingFixture('beta');

    $betaTrip = $beta['trip'];

    $this->actingAs($alpha['user'], 'sanctum')
        ->postJson('/api/v1/bookings', [
            'trip_id' => $betaTrip->id,
            'seat_id' => $beta['seat']->id,
            'pickup_stop_id' => $betaTrip->tripStops->firstWhere('sequence_order', 1)->id,
            'dropoff_stop_id' => $betaTrip->tripStops->firstWhere('sequence_order', 2)->id,
            'payment_method' => 'operator_cash',
        ])
        ->assertNotFound();

    expect(Booking::query()->withoutGlobalScopes()->count())
        ->toBe(0, 'a booking was created across a tenant boundary');
});

it('still lets a passenger book inside their own tenant', function (): void {
    // Closing the hole must not close the product.
    $alpha = tenantBookingFixture('alpha');
    tenantBookingFixture('beta');

    $trip = $alpha['trip'];

    $this->actingAs($alpha['user'], 'sanctum')
        ->postJson('/api/v1/bookings', [
            'trip_id' => $trip->id,
            'seat_id' => $alpha['seat']->id,
            'pickup_stop_id' => $trip->tripStops->firstWhere('sequence_order', 1)->id,
            'dropoff_stop_id' => $trip->tripStops->firstWhere('sequence_order', 2)->id,
            'payment_method' => 'operator_cash',
        ])
        ->assertCreated();

    $booking = Booking::query()->withoutGlobalScopes()->firstOrFail();

    expect($booking->tenant_id)->toBe($alpha['tenant']->id)
        ->and($booking->passenger_id)->toBe($alpha['passenger']->id);
});
