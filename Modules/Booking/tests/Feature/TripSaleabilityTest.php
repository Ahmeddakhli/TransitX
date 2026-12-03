<?php

declare(strict_types=1);

use Modules\Booking\Models\Booking;
use Modules\Operations\Enums\TripStatus;
use Modules\Organization\Enums\MarketplaceApprovalStatus;

/**
 * Which trips may still be sold.
 *
 * `CreateBookingAction` loads the trip, checks the seat, the segment, the
 * stops, the fare and the coupon — and never looks at `trips.status`. Nothing
 * upstream covers for it: `TripSearchController` only lists sellable trips, but
 * booking takes a `trip_id` directly, so the search filter is a UI convenience
 * rather than a control.
 *
 * Selling a seat on a cancelled trip takes money for a journey the operator
 * has already called off, and the passenger gets a confirmed booking and a QR
 * code for it. Selling one on a completed trip books a seat on a bus that has
 * already arrived.
 *
 * `in_progress` is deliberately NOT blocked here: a counter agent selling to
 * someone joining at a later stop on a running service is a real operation,
 * and refusing it would be a product change rather than a fix. It is recorded
 * as an open question in docs/testing/full-test-report.md.
 */
function saleAttempt(array $fx): \Illuminate\Testing\TestResponse
{
    $trip = $fx['trip'];

    return test()->actingAs($fx['user'], 'sanctum')->postJson('/api/v1/bookings', [
        'trip_id' => $trip->id,
        'seat_id' => $fx['seat']->id,
        'pickup_stop_id' => $trip->tripStops->firstWhere('sequence_order', 1)->id,
        'dropoff_stop_id' => $trip->tripStops->firstWhere('sequence_order', 2)->id,
        'payment_method' => 'wallet',
    ]);
}

it('refuses to sell a seat on a cancelled trip', function (): void {
    $fx = tenantBookingFixture('cancelled');
    $fx['trip']->forceFill(['status' => TripStatus::Cancelled])->save();

    saleAttempt($fx)->assertStatus(422);

    expect(Booking::query()->withoutGlobalScopes()->count())
        ->toBe(0, 'a seat was sold on a cancelled trip');
});

it('refuses to sell a seat on a completed trip', function (): void {
    $fx = tenantBookingFixture('completed');
    $fx['trip']->forceFill(['status' => TripStatus::Completed])->save();

    saleAttempt($fx)->assertStatus(422);

    expect(Booking::query()->withoutGlobalScopes()->count())
        ->toBe(0, 'a seat was sold on a trip that had already arrived');
});

it('still sells a seat on a scheduled trip', function (): void {
    $fx = tenantBookingFixture('scheduled');

    expect($fx['trip']->status)->toBe(TripStatus::Scheduled);

    saleAttempt($fx)->assertCreated();

    expect(Booking::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('still sells a seat on a trip that is boarding', function (): void {
    // Boarding is the busiest moment at the counter, not a closed sale.
    $fx = tenantBookingFixture('boarding');
    $fx['trip']->forceFill(['status' => TripStatus::Boarding])->save();

    saleAttempt($fx)->assertCreated();
});

it('still sells a seat on a delayed trip', function (): void {
    // A delayed trip is still going to run.
    $fx = tenantBookingFixture('delayed');
    $fx['trip']->forceFill(['status' => TripStatus::Delayed])->save();

    saleAttempt($fx)->assertCreated();
});

it('refuses direct booking when the operator has not been approved for the marketplace', function (): void {
    $fx = tenantBookingFixture('notappr');
    $fx['tenant']->update([
        'marketplace_status' => MarketplaceApprovalStatus::PendingReview,
    ]);

    saleAttempt($fx)->assertStatus(422);

    expect(Booking::query()->withoutGlobalScopes()->count())
        ->toBe(0, 'a booking bypassed operator marketplace approval');
});
