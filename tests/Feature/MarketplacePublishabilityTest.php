<?php

declare(strict_types=1);

use Modules\Booking\Actions\CreateBookingAction;
use Modules\Booking\Models\Booking;
use Modules\Booking\Models\SeatHold;
use Modules\Operations\Models\Route;
use Modules\Operations\Models\Trip;
use Modules\Organization\Actions\ProvisionTenantAction;
use Modules\Organization\Enums\MarketplaceApprovalStatus;
use Modules\Organization\Enums\TenantStatus;
use Modules\Organization\Models\MarketplaceReviewLog;

it('provisions new operators as pending marketplace review by default', function (): void {
    $result = app(ProvisionTenantAction::class)->execute(
        companyName: 'Pending Operator',
        adminName: 'Pending Admin',
        adminEmail: 'pending-operator@test.test',
        adminPassword: 'password',
    );

    expect($result['tenant']->fresh()->marketplace_status)
        ->toBe(MarketplaceApprovalStatus::PendingReview)
        ->and($result['tenant']->fresh()->isMarketplacePublishable())
        ->toBeFalse();
});

it('only includes explicitly approved and operational operators in public trip queries', function (): void {
    $approved = tenantBookingFixture('approved');
    $pending = tenantBookingFixture('pending');
    $rejected = tenantBookingFixture('rejected');
    $draft = tenantBookingFixture('draft');
    $suspended = tenantBookingFixture('market-suspended');
    $operationalSuspended = tenantBookingFixture('op-susp');
    $expired = tenantBookingFixture('expired-trial');

    $pending['tenant']->update(['marketplace_status' => MarketplaceApprovalStatus::PendingReview]);
    $draft['tenant']->update(['marketplace_status' => MarketplaceApprovalStatus::Draft]);
    $rejected['tenant']->update(['marketplace_status' => MarketplaceApprovalStatus::Rejected]);
    $suspended['tenant']->update(['marketplace_status' => MarketplaceApprovalStatus::Suspended]);
    $operationalSuspended['tenant']->update(['status' => TenantStatus::Suspended]);
    $expired['tenant']->update([
        'marketplace_status' => MarketplaceApprovalStatus::Approved,
        'status' => TenantStatus::Trial,
        'trial_ends_at' => now()->subDay()->toDateString(),
    ]);

    $visibleIds = Trip::withoutGlobalScopes()->marketplacePublishable()->pluck('id')->all();

    expect($visibleIds)
        ->toContain($approved['trip']->id)
        ->not->toContain($pending['trip']->id)
        ->not->toContain($draft['trip']->id)
        ->not->toContain($rejected['trip']->id)
        ->not->toContain($suspended['trip']->id)
        ->not->toContain($operationalSuspended['trip']->id)
        ->not->toContain($expired['trip']->id);
});

it('blocks a direct booking attempt for an operator awaiting review', function (): void {
    $fixture = tenantBookingFixture('booking-pending');
    $fixture['tenant']->update([
        'marketplace_status' => MarketplaceApprovalStatus::PendingReview,
    ]);

    expect(fn () => bookFixtureSeat($fixture))
        ->toThrow(InvalidArgumentException::class, 'not approved for marketplace bookings');

    expect(Booking::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('allows a direct booking for an approved active operator', function (): void {
    $fixture = tenantBookingFixture('booking-approved');

    expect($fixture['tenant']->isMarketplacePublishable())->toBeTrue();

    $booking = bookFixtureSeat($fixture);

    expect($booking)->toBeInstanceOf(Booking::class)
        ->and(Booking::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('keeps approved operators with a valid trial operational through the trial end date', function (): void {
    $fixture = tenantBookingFixture('trial-today');
    $fixture['tenant']->update([
        'status' => TenantStatus::Trial,
        'trial_ends_at' => now()->toDateString(),
    ]);

    expect($fixture['tenant']->fresh()->isMarketplacePublishable())->toBeTrue();
});


it('records marketplace approval transitions and their review reason in the activity log', function (): void {
    $fixture = tenantBookingFixture('review-audit');

    $fixture['tenant']->update([
        'marketplace_status' => MarketplaceApprovalStatus::Rejected,
        'marketplace_review_reason' => 'Operator documents require re-verification.',
    ]);

    $review = MarketplaceReviewLog::query()
        ->where('tenant_id', $fixture['tenant']->id)
        ->latest('id')
        ->firstOrFail();

    expect($review->previous_status)->toBe(MarketplaceApprovalStatus::Approved->value)
        ->and($review->new_status)->toBe(MarketplaceApprovalStatus::Rejected->value)
        ->and($review->reason)->toBe('Operator documents require re-verification.');

    expect(fn () => $review->update(['reason' => 'tampered']))
        ->toThrow(LogicException::class, 'append-only');
});


it('hides unapproved trips from seat selection and checkout before any seat hold is placed', function (): void {
    $fixture = tenantBookingFixture('checkout-pending');
    $fixture['tenant']->update([
        'marketplace_status' => MarketplaceApprovalStatus::PendingReview,
    ]);

    $this->get(route('website.booking.seats', [
        'locale' => 'en',
        'trip' => $fixture['trip']->id,
    ]))->assertNotFound();

    $this->get(route('website.booking.checkout', [
        'locale' => 'en',
        'trip' => $fixture['trip']->id,
        'seat' => $fixture['seat']->id,
        'pickup' => $fixture['trip']->tripStops->firstWhere('sequence_order', 1)->id,
        'dropoff' => $fixture['trip']->tripStops->firstWhere('sequence_order', 2)->id,
        'from' => 1,
        'to' => 2,
    ]))->assertNotFound();

    expect(SeatHold::query()->count())->toBe(0);
});

it('blocks a direct seat hold for an operator that is not marketplace-approved', function (): void {
    $fixture = tenantBookingFixture('hold-pending');
    $fixture['tenant']->update([
        'marketplace_status' => MarketplaceApprovalStatus::PendingReview,
    ]);

    expect(fn () => app(\Modules\Booking\Actions\CreateHoldAction::class)->execute(
        tripId: $fixture['trip']->id,
        seatId: $fixture['seat']->id,
        fromStopSequence: 1,
        toStopSequence: 2,
        heldBy: 'session:unapproved',
    ))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

    expect(SeatHold::query()->count())->toBe(0);
});

it('does not publish a trip when its route is inactive or an endpoint station is inactive', function (): void {
    $inactiveRouteFixture = tenantBookingFixture('routeinactive');
    $inactiveRoute = Route::withoutGlobalScopes()->findOrFail($inactiveRouteFixture['trip']->route_id);
    $inactiveRoute->update(['is_active' => false]);
    app()->instance('currentTenant', $inactiveRouteFixture['tenant']);

    expect(Trip::withoutGlobalScopes()->marketplacePublishable()->whereKey($inactiveRouteFixture['trip']->id)->exists())
        ->toBeFalse();

    app()->instance('currentTenant', null);

    $inactiveStationFixture = tenantBookingFixture('stationinactive');
    $inactiveStationRoute = Route::withoutGlobalScopes()->findOrFail($inactiveStationFixture['trip']->route_id);
    $inactiveStationRoute->originStation->update(['is_active' => false]);
    app()->instance('currentTenant', $inactiveStationFixture['tenant']);

    expect(Trip::withoutGlobalScopes()->marketplacePublishable()->whereKey($inactiveStationFixture['trip']->id)->exists())
        ->toBeFalse();
});

it('rejects direct booking when the route or an endpoint station is inactive', function (): void {
    $inactiveRouteFixture = tenantBookingFixture('bookrouteinactive');
    $route = Route::withoutGlobalScopes()->findOrFail($inactiveRouteFixture['trip']->route_id);
    $route->update(['is_active' => false]);

    expect(fn () => bookFixtureSeat($inactiveRouteFixture))
        ->toThrow(InvalidArgumentException::class, 'route is not currently available');

    $inactiveStationFixture = tenantBookingFixture('bookstationinactive');
    $stationRoute = Route::withoutGlobalScopes()->findOrFail($inactiveStationFixture['trip']->route_id);
    $stationRoute->originStation->update(['is_active' => false]);

    expect(fn () => bookFixtureSeat($inactiveStationFixture))
        ->toThrow(InvalidArgumentException::class, 'station is not available for booking');
});

it('rejects mismatched pickup and dropoff stop IDs even when the supplied sequence looks valid', function (): void {
    $fixture = tenantBookingFixture('forgedsegment');
    $trip = $fixture['trip'];
    $stops = $trip->tripStops->sortBy('sequence_order')->values();

    expect(fn () => app(CreateBookingAction::class)->execute(
        tripId: $trip->id,
        passengerId: $fixture['passenger']->id,
        seatId: $fixture['seat']->id,
        pickupStopId: $stops[1]->id,
        dropoffStopId: $stops[0]->id,
        fromStopSequence: 1,
        toStopSequence: 2,
    ))->toThrow(InvalidArgumentException::class, 'must match their selected route segment');

    expect(Booking::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('rejects seat holds for inactive stations and invalid stop segments', function (): void {
    $fixture = tenantBookingFixture('holdinactive');
    $trip = $fixture['trip'];
    $route = Route::withoutGlobalScopes()->findOrFail($trip->route_id);
    $route->destinationStation->update(['is_active' => false]);

    expect(fn () => app(\Modules\Booking\Actions\CreateHoldAction::class)->execute(
        tripId: $trip->id,
        seatId: $fixture['seat']->id,
        fromStopSequence: 1,
        toStopSequence: 2,
        heldBy: 'session:inactive',
    ))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

    $route->destinationStation->update(['is_active' => true]);
    $trip->tripStops->firstWhere('sequence_order', 1)->update(['pickup_allowed' => false]);

    expect(fn () => app(\Modules\Booking\Actions\CreateHoldAction::class)->execute(
        tripId: $trip->id,
        seatId: $fixture['seat']->id,
        fromStopSequence: 1,
        toStopSequence: 2,
        heldBy: 'session:invalid-stop',
    ))->toThrow(InvalidArgumentException::class, 'segment is not available');

    expect(SeatHold::query()->count())->toBe(0);
});
