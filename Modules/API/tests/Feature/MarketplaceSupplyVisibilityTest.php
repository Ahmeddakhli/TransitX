<?php

declare(strict_types=1);

use Laravel\Sanctum\Sanctum;
use Modules\Organization\Enums\MarketplaceApprovalStatus;
use Modules\Booking\Models\Booking;

it('hides pending marketplace operators from API search, seat maps, and direct booking', function (): void {
    $fixture = tenantBookingFixture('api-pending-supply');
    $fixture['tenant']->update([
        'marketplace_status' => MarketplaceApprovalStatus::PendingReview,
    ]);

    $trip = $fixture['trip'];
    $pickup = $trip->tripStops->firstWhere('sequence_order', 1);
    $dropoff = $trip->tripStops->firstWhere('sequence_order', 2);

    Sanctum::actingAs($fixture['user']);

    $this->getJson('/api/v1/trips?' . http_build_query([
        'origin_station_id' => $pickup->station_id,
        'destination_station_id' => $dropoff->station_id,
        'departure_date' => $trip->departure_date->toDateString(),
    ]))
        ->assertOk()
        ->assertJsonPath('data.trips', []);

    $this->getJson("/api/v1/trips/{$trip->id}/seats")
        ->assertNotFound();

    $this->postJson('/api/v1/bookings', [
        'trip_id' => $trip->id,
        'seat_id' => $fixture['seat']->id,
        'pickup_stop_id' => $pickup->id,
        'dropoff_stop_id' => $dropoff->id,
        'payment_method' => 'operator_cash',
    ])->assertNotFound();

    expect(Booking::query()->withoutGlobalScopes()
        ->where('trip_id', $trip->id)->count())->toBe(0);
});
