<?php

declare(strict_types=1);

use Modules\Booking\Services\TripMapDataService;
use Modules\Geography\Models\Station;
use Modules\Operations\Models\Trip;

it('returns only active coordinate stations that originate approved trips on the requested date', function (): void {
    $fixture = tenantBookingFixture('mapcounts');
    $route = $fixture['trip']->route;
    $route->originStation->update([
        'latitude' => 30.0444,
        'longitude' => 31.2357,
    ]);
    $route->destinationStation->update([
        'latitude' => 31.2001,
        'longitude' => 29.9187,
    ]);

    $date = $fixture['trip']->scheduled_departure->toDateString();
    $stations = app(TripMapDataService::class)->getStationsWithTripCounts($date);

    expect($stations)->toHaveCount(1)
        ->and($stations[0]['id'])->toBe($route->originStation->id)
        ->and($stations[0]['trip_count'])->toBe(1)
        ->and($stations[0]['latitude'])->toBe(30.0444)
        ->and($stations[0]['longitude'])->toBe(31.2357);

    $fixture['tenant']->update(['marketplace_status' => 'pending_review']);

    expect(app(TripMapDataService::class)->getStationsWithTripCounts($date))->toBeEmpty();
});

it('groups public trips by coordinate-bearing origin with seat availability and route details', function (): void {
    $fixture = tenantBookingFixture('mapgroup');
    $route = $fixture['trip']->route;
    $route->originStation->update([
        'latitude' => 30.0444,
        'longitude' => 31.2357,
    ]);
    $route->destinationStation->update([
        'latitude' => 31.2001,
        'longitude' => 29.9187,
    ]);

    $groups = app(TripMapDataService::class)->getTripsByOriginStation(
        $fixture['trip']->scheduled_departure->toDateString(),
    );

    expect($groups)->toHaveKey($route->originStation->id)
        ->and($groups[$route->originStation->id]['station']['name'])->toBe($route->originStation->display_name)
        ->and($groups[$route->originStation->id]['trips'])->toHaveCount(1)
        ->and($groups[$route->originStation->id]['trips'][0])->toMatchArray([
            'id' => $fixture['trip']->id,
            'route_name' => $route->name,
            'available_seats_count' => 2,
            'from_sequence' => 1,
            'to_sequence' => 2,
        ])
        ->and($groups[$route->originStation->id]['trips'][0]['destination']['id'])
        ->toBe($route->destinationStation->id);
});

it('omits stations and trips without coordinates from map payloads', function (): void {
    $fixture = tenantBookingFixture('mapmissingcoords');
    $route = $fixture['trip']->route;
    $route->originStation->update(['latitude' => null, 'longitude' => null]);
    $route->destinationStation->update(['latitude' => 31.2001, 'longitude' => 29.9187]);

    $service = app(TripMapDataService::class);
    $date = $fixture['trip']->scheduled_departure->toDateString();

    expect($service->getStationsWithTripCounts($date))->toBeEmpty()
        ->and($service->getTripsByOriginStation($date))->toBeEmpty();

    $routeCoordinates = $service->getTripRouteCoordinates($fixture['trip']->id);

    expect($routeCoordinates)->toHaveCount(1)
        ->and($routeCoordinates[0]['name'])->toBe($route->destinationStation->display_name)
        ->and($routeCoordinates[0]['sequence'])->toBe(2);
});

it('keeps trip coordinates available to existing passengers after operator suspension', function (): void {
    $fixture = tenantBookingFixture('mapsuspended');
    $route = $fixture['trip']->route;
    $route->originStation->update(['latitude' => 30.0444, 'longitude' => 31.2357]);
    $route->destinationStation->update(['latitude' => 31.2001, 'longitude' => 29.9187]);
    $fixture['tenant']->update(['status' => \Modules\Organization\Enums\TenantStatus::Suspended]);

    $coordinates = app(TripMapDataService::class)->getTripRouteCoordinates($fixture['trip']->id);

    expect($coordinates)->toHaveCount(2)
        ->and($coordinates[0]['latitude'])->toBe(30.0444)
        ->and($coordinates[1]['longitude'])->toBe(29.9187);
});
