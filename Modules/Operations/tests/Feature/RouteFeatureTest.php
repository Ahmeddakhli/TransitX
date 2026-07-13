<?php

declare(strict_types=1);

use Modules\Geography\Models\City;
use Modules\Geography\Models\Country;
use Modules\Geography\Models\Governorate;
use Modules\Geography\Models\Station;
use Modules\Operations\Models\Route;
use Modules\Operations\Models\RouteStop;
use Modules\Organization\Actions\ProvisionTenantAction;

beforeEach(function (): void {
    $this->t = (new ProvisionTenantAction())->execute(
        companyName: 'Test Transport',
        adminName: 'Admin',
        adminEmail: 'admin@test.test',
        adminPassword: 'password',
    );

    $this->branch = $this->t['branch'];
    $this->tenant = $this->t['tenant'];

    // Geography chain
    $country = Country::query()->create([
        'name' => 'Egypt',
        'iso2' => 'EG',
        'iso3' => 'EGY',
        'is_active' => true,
        'sort_order' => 1,
    ]);
    $governorate = Governorate::query()->create([
        'country_id' => $country->id,
        'name' => 'Cairo',
        'is_active' => true,
        'sort_order' => 1,
    ]);
    $city = City::query()->create([
        'governorate_id' => $governorate->id,
        'name' => 'Cairo',
        'is_active' => true,
        'sort_order' => 1,
    ]);
    $this->originStation = Station::query()->create([
        'city_id' => $city->id,
        'name' => 'Cairo Terminal',
        'code' => 'CAIRO-T',
        'type' => Station::TYPE_TERMINAL,
        'is_active' => true,
        'sort_order' => 1,
    ]);
    $this->midStation1 = Station::query()->create([
        'city_id' => $city->id,
        'name' => 'Damanhour Stop',
        'code' => 'DAMANHOUR',
        'type' => Station::TYPE_ROADSIDE_STOP,
        'is_active' => true,
        'sort_order' => 2,
    ]);
    $this->midStation2 = Station::query()->create([
        'city_id' => $city->id,
        'name' => 'Kafr El Dawwar',
        'code' => 'KAFR-D',
        'type' => Station::TYPE_ROADSIDE_STOP,
        'is_active' => true,
        'sort_order' => 3,
    ]);
    $this->destStation = Station::query()->create([
        'city_id' => $city->id,
        'name' => 'Alexandria Terminal',
        'code' => 'ALEX-T',
        'type' => Station::TYPE_TERMINAL,
        'is_active' => true,
        'sort_order' => 4,
    ]);
});

test('creates a route with ordered stops', function (): void {
    $route = Route::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'Cairo → Alexandria',
        'origin_station_id' => $this->originStation->id,
        'destination_station_id' => $this->destStation->id,
        'distance_km' => 220,
        'estimated_duration_minutes' => 180,
        'round_trip_discount_percent' => 10,
        'is_active' => true,
    ]);

    expect($route->name)->toBe('Cairo → Alexandria')
        ->and($route->origin_station_id)->toBe($this->originStation->id)
        ->and($route->destination_station_id)->toBe($this->destStation->id)
        ->and($route->distance_km)->toBe(220)
        ->and($route->estimated_duration_minutes)->toBe(180)
        ->and($route->round_trip_discount_percent)->toBe(10)
        ->and($route->is_active)->toBeTrue();
});

test('route stops maintain sequence order when created in order', function (): void {
    $route = Route::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'Cairo → Alexandria',
        'origin_station_id' => $this->originStation->id,
        'destination_station_id' => $this->destStation->id,
        'distance_km' => 220,
        'estimated_duration_minutes' => 180,
        'is_active' => true,
    ]);

    // Create stops in sequence order
    RouteStop::query()->create([
        'route_id' => $route->id,
        'station_id' => $this->originStation->id,
        'sequence_order' => 1,
        'time_offset_minutes' => 0,
        'fare_from_origin' => 0,
        'pickup_allowed' => true,
        'dropoff_allowed' => false,
    ]);
    RouteStop::query()->create([
        'route_id' => $route->id,
        'station_id' => $this->midStation1->id,
        'sequence_order' => 2,
        'time_offset_minutes' => 60,
        'fare_from_origin' => 15000,
        'pickup_allowed' => true,
        'dropoff_allowed' => true,
    ]);
    RouteStop::query()->create([
        'route_id' => $route->id,
        'station_id' => $this->midStation2->id,
        'sequence_order' => 3,
        'time_offset_minutes' => 120,
        'fare_from_origin' => 22000,
        'pickup_allowed' => true,
        'dropoff_allowed' => true,
    ]);
    RouteStop::query()->create([
        'route_id' => $route->id,
        'station_id' => $this->destStation->id,
        'sequence_order' => 4,
        'time_offset_minutes' => 180,
        'fare_from_origin' => 30000,
        'pickup_allowed' => false,
        'dropoff_allowed' => true,
    ]);

    // Reload with stops ordered
    $route->refresh();
    $stops = $route->routeStops;

    expect($stops)->toHaveCount(4);

    // Verify sequence order
    expect($stops[0]->sequence_order)->toBe(1)
        ->and($stops[0]->station_id)->toBe($this->originStation->id)
        ->and($stops[0]->time_offset_minutes)->toBe(0)
        ->and($stops[0]->fare_from_origin)->toBe(0)
        ->and($stops[0]->pickup_allowed)->toBeTrue()
        ->and($stops[0]->dropoff_allowed)->toBeFalse();

    expect($stops[1]->sequence_order)->toBe(2)
        ->and($stops[1]->station_id)->toBe($this->midStation1->id)
        ->and($stops[1]->time_offset_minutes)->toBe(60)
        ->and($stops[1]->fare_from_origin)->toBe(15000)
        ->and($stops[1]->pickup_allowed)->toBeTrue()
        ->and($stops[1]->dropoff_allowed)->toBeTrue();

    expect($stops[2]->sequence_order)->toBe(3)
        ->and($stops[2]->station_id)->toBe($this->midStation2->id)
        ->and($stops[2]->time_offset_minutes)->toBe(120)
        ->and($stops[2]->fare_from_origin)->toBe(22000);

    expect($stops[3]->sequence_order)->toBe(4)
        ->and($stops[3]->station_id)->toBe($this->destStation->id)
        ->and($stops[3]->time_offset_minutes)->toBe(180)
        ->and($stops[3]->fare_from_origin)->toBe(30000)
        ->and($stops[3]->pickup_allowed)->toBeFalse()
        ->and($stops[3]->dropoff_allowed)->toBeTrue();
});

test('route returns stops ordered by sequence_order regardless of creation order', function (): void {
    $route = Route::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'Cairo → Alexandria',
        'origin_station_id' => $this->originStation->id,
        'destination_station_id' => $this->destStation->id,
        'distance_km' => 220,
        'estimated_duration_minutes' => 180,
        'is_active' => true,
    ]);

    // Create stops OUT of sequence order — the relationship should still return them ordered
    RouteStop::query()->create([
        'route_id' => $route->id,
        'station_id' => $this->midStation1->id,
        'sequence_order' => 2,
        'time_offset_minutes' => 60,
        'fare_from_origin' => 15000,
        'pickup_allowed' => true,
        'dropoff_allowed' => true,
    ]);
    RouteStop::query()->create([
        'route_id' => $route->id,
        'station_id' => $this->destStation->id,
        'sequence_order' => 3,
        'time_offset_minutes' => 180,
        'fare_from_origin' => 30000,
        'pickup_allowed' => false,
        'dropoff_allowed' => true,
    ]);
    RouteStop::query()->create([
        'route_id' => $route->id,
        'station_id' => $this->originStation->id,
        'sequence_order' => 1,
        'time_offset_minutes' => 0,
        'fare_from_origin' => 0,
        'pickup_allowed' => true,
        'dropoff_allowed' => false,
    ]);

    $route->refresh();
    $stops = $route->routeStops;

    expect($stops)->toHaveCount(3);

    // Should be ordered 1, 2, 3 regardless of creation order
    expect($stops[0]->sequence_order)->toBe(1)
        ->and($stops[0]->station_id)->toBe($this->originStation->id);

    expect($stops[1]->sequence_order)->toBe(2)
        ->and($stops[1]->station_id)->toBe($this->midStation1->id);

    expect($stops[2]->sequence_order)->toBe(3)
        ->and($stops[2]->station_id)->toBe($this->destStation->id);
});

test('route stores correct origin and destination station references', function (): void {
    $route = Route::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'Cairo → Alexandria',
        'origin_station_id' => $this->originStation->id,
        'destination_station_id' => $this->destStation->id,
        'distance_km' => 220,
        'estimated_duration_minutes' => 180,
        'is_active' => true,
    ]);

    $route->refresh();

    expect($route->originStation->id)->toBe($this->originStation->id)
        ->and($route->originStation->name)->toBe('Cairo Terminal')
        ->and($route->destinationStation->id)->toBe($this->destStation->id)
        ->and($route->destinationStation->name)->toBe('Alexandria Terminal');
});

test('cascade delete route removes its stops on force delete', function (): void {
    $route = Route::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'Cairo → Alexandria',
        'origin_station_id' => $this->originStation->id,
        'destination_station_id' => $this->destStation->id,
        'distance_km' => 220,
        'estimated_duration_minutes' => 180,
        'round_trip_discount_percent' => 10,
        'is_active' => true,
    ]);

    RouteStop::query()->create([
        'route_id' => $route->id,
        'station_id' => $this->originStation->id,
        'sequence_order' => 1,
        'time_offset_minutes' => 0,
        'fare_from_origin' => 0,
        'pickup_allowed' => true,
        'dropoff_allowed' => false,
    ]);
    RouteStop::query()->create([
        'route_id' => $route->id,
        'station_id' => $this->destStation->id,
        'sequence_order' => 2,
        'time_offset_minutes' => 180,
        'fare_from_origin' => 30000,
        'pickup_allowed' => false,
        'dropoff_allowed' => true,
    ]);

    expect(RouteStop::query()->where('route_id', $route->id)->count())->toBe(2);

    // Soft delete first
    $route->delete();

    // Soft-deleted route not visible in normal queries
    expect(Route::query()->where('id', $route->id)->count())->toBe(0)
        // But stops still exist (cascade doesn't trigger on soft delete)
        ->and(RouteStop::query()->where('route_id', $route->id)->count())->toBe(2);

    // Force delete to trigger cascade
    $route->forceDelete();

    expect(Route::query()->where('id', $route->id)->count())->toBe(0)
        ->and(RouteStop::query()->where('route_id', $route->id)->count())->toBe(0);
});
