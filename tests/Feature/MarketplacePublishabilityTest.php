<?php

declare(strict_types=1);

use Modules\Booking\Models\Booking;
use Modules\Booking\Models\SeatHold;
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

    expect(fn () => app(\\Modules\\Booking\\Actions\\CreateHoldAction::class)->execute(
        tripId: $fixture['trip']->id,
        seatId: $fixture['seat']->id,
        fromStopSequence: 1,
        toStopSequence: 2,
        heldBy: 'session:unapproved',
    ))->toThrow(\\Illuminate\\Database\\Eloquent\\ModelNotFoundException::class);

    expect(SeatHold::query()->count())->toBe(0);
});
