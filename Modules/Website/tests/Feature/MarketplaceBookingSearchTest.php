<?php

declare(strict_types=1);

use Livewire\Livewire;
use Modules\Booking\Services\TripMapDataService;
use Modules\Operations\Models\Route;
use Modules\Organization\Enums\MarketplaceApprovalStatus;
use Modules\Organization\Enums\TenantStatus;
use Modules\Website\Livewire\BookingSearch;
use Modules\Website\Livewire\HomePage;

it('does not expose stations or route defaults for operators awaiting marketplace review', function (): void {
    $approved = tenantBookingFixture('srchok');
    $pending = tenantBookingFixture('srchhd');
    $pending['tenant']->update([
        'marketplace_status' => MarketplaceApprovalStatus::PendingReview,
    ]);

    $approvedRoute = Route::withoutGlobalScopes()->findOrFail($approved['trip']->route_id);
    $pendingRoute = Route::withoutGlobalScopes()->findOrFail($pending['trip']->route_id);

    $component = Livewire::test(BookingSearch::class);
    $stationIds = collect($component->get('stations'))->pluck('id')->all();
    $routeDefaults = $component->get('routeDefaults');

    expect($stationIds)
        ->toContain($approvedRoute->origin_station_id)
        ->not->toContain($pendingRoute->origin_station_id)
        ->and(array_keys($routeDefaults))
        ->toContain($approvedRoute->id)
        ->not->toContain($pendingRoute->id);
});

it('limits public search and map discovery to approved operator trips', function (): void {
    $approved = tenantBookingFixture('mapok');
    $pending = tenantBookingFixture('maphd');
    $pending['tenant']->update([
        'marketplace_status' => MarketplaceApprovalStatus::PendingReview,
    ]);

    $approvedRoute = Route::withoutGlobalScopes()->findOrFail($approved['trip']->route_id);
    $pendingRoute = Route::withoutGlobalScopes()->findOrFail($pending['trip']->route_id);
    $approvedRoute->originStation->update(['latitude' => 30.0444, 'longitude' => 31.2357]);
    $pendingRoute->originStation->update(['latitude' => 30.0500, 'longitude' => 31.2400]);

    $date = $approved['trip']->scheduled_departure->toDateString();

    $component = Livewire::test(BookingSearch::class)
        ->set('originStationId', $approvedRoute->origin_station_id)
        ->set('destinationStationId', $approvedRoute->destination_station_id)
        ->set('departureDate', $date)
        ->call('search');

    $tripIds = collect($component->get('trips'))->pluck('id')->all();

    expect($tripIds)
        ->toContain($approved['trip']->id)
        ->not->toContain($pending['trip']->id);

    $component->call('loadMapData');

    $mapStationIds = collect($component->get('mapStations'))->pluck('id')->all();
    $mapTripStationIds = array_keys($component->get('mapTripData'));

    expect($mapStationIds)
        ->toContain($approvedRoute->origin_station_id)
        ->not->toContain($pendingRoute->origin_station_id)
        ->and($mapTripStationIds)
        ->toContain($approvedRoute->origin_station_id)
        ->not->toContain($pendingRoute->origin_station_id);
});

it('keeps route coordinates available to existing passengers after an operator is suspended', function (): void {
    $fixture = tenantBookingFixture('maptrack');
    $route = Route::withoutGlobalScopes()->findOrFail($fixture['trip']->route_id);
    $route->originStation->update(['latitude' => 30.0444, 'longitude' => 31.2357]);
    $route->destinationStation->update(['latitude' => 31.2001, 'longitude' => 29.9187]);

    $fixture['tenant']->update(['status' => TenantStatus::Suspended]);

    $coordinates = app(TripMapDataService::class)->getTripRouteCoordinates($fixture['trip']->id);

    expect($coordinates)
        ->toHaveCount(2)
        ->and($coordinates[0]['latitude'])->toBe(30.0444)
        ->and($coordinates[1]['longitude'])->toBe(29.9187);
});

it('limits homepage station pickers to active routes of approved operators', function (): void {
    $approved = tenantBookingFixture('homeapproved');
    $pending = tenantBookingFixture('homeunapproved');
    $pending['tenant']->update([
        'marketplace_status' => MarketplaceApprovalStatus::PendingReview,
    ]);

    $approvedRoute = Route::withoutGlobalScopes()->findOrFail($approved['trip']->route_id);
    $pendingRoute = Route::withoutGlobalScopes()->findOrFail($pending['trip']->route_id);
    $approvedRoute->originStation->update(['name' => 'Approved Public Station']);
    $pendingRoute->originStation->update(['name' => 'Unapproved Private Station']);

    Livewire::test(HomePage::class)
        ->assertSee('Approved Public Station')
        ->assertDontSee('Unapproved Private Station');
});

it('does not expose inactive stops as public station choices or route defaults', function (): void {
    $fixture = tenantBookingFixture('inactivepublicstop');
    $route = Route::withoutGlobalScopes()->findOrFail($fixture['trip']->route_id);
    $inactiveStation = $route->originStation;
    $inactiveStation->update(['is_active' => false, 'name' => 'Inactive Public Stop']);

    $component = Livewire::test(BookingSearch::class);
    $stationIds = collect($component->get('stations'))->pluck('id')->all();
    $routeDefaults = $component->get('routeDefaults');

    expect($stationIds)
        ->not->toContain($inactiveStation->id)
        ->and($routeDefaults)
        ->not->toHaveKey($route->id);
});
