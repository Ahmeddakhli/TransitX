<?php

declare(strict_types=1);

use Modules\Geography\Models\City;
use Modules\Geography\Models\Country;
use Modules\Geography\Models\Governorate;
use Modules\Geography\Models\Station;
use Modules\Operations\Models\Route;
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
        'name_ar' => 'القاهرة',
        'is_active' => true,
        'sort_order' => 1,
    ]);

    $origin = Station::query()->create([
        'city_id' => $city->id,
        'name' => 'Cairo Terminal',
        'name_ar' => 'محطة القاهرة',
        'code' => 'CAIRO-T',
        'type' => Station::TYPE_TERMINAL,
        'is_active' => true,
        'sort_order' => 1,
    ]);

    $destination = Station::query()->create([
        'city_id' => $city->id,
        'name' => 'Alexandria Station',
        'name_ar' => 'محطة الإسكندرية',
        'code' => 'ALEX',
        'type' => Station::TYPE_TERMINAL,
        'is_active' => true,
        'sort_order' => 2,
    ]);

    $minya = Station::query()->create([
        'city_id' => $city->id,
        'name' => 'Minya Station',
        'name_ar' => 'محطة المنيا',
        'code' => 'MINYA',
        'type' => Station::TYPE_TERMINAL,
        'is_active' => true,
        'sort_order' => 3,
    ]);

    // Create test routes
    Route::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'Cairo → Alexandria',
        'name_ar' => 'القاهرة → الإسكندرية',
        'origin_station_id' => $origin->id,
        'destination_station_id' => $destination->id,
        'distance_km' => 220,
        'estimated_duration_minutes' => 180,
        'is_active' => true,
    ]);

    Route::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'Cairo → Minya',
        'name_ar' => 'القاهرة → المنيا',
        'origin_station_id' => $origin->id,
        'destination_station_id' => $minya->id,
        'distance_km' => 250,
        'estimated_duration_minutes' => 240,
        'is_active' => true,
    ]);

    Route::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'Alexandria → Marsa Matruh',
        'name_ar' => 'الإسكندرية → مرسى مطروح',
        'origin_station_id' => $destination->id,
        'destination_station_id' => $minya->id,
        'distance_km' => 300,
        'estimated_duration_minutes' => 270,
        'is_active' => false,
    ]);
});

it('searches routes by English name', function (): void {
    $results = Route::search('Cairo →')->get();

    expect($results)->toHaveCount(2);
});

it('searches routes by Arabic name', function (): void {
    $results = Route::search('القاهرة →')->get();

    expect($results)->toHaveCount(2);
});

it('searches routes by origin station name', function (): void {
    $results = Route::search('Alexandria Station')->get();

    // Matches Route 1 (destination) and Route 3 (origin)
    expect($results)->toHaveCount(2);

    // Both matching routes involve Alexandria Station
    $originMatches = $results->filter(fn (Route $r) => $r->originStation->name === 'Alexandria Station');
    expect($originMatches)->toHaveCount(1);
});

it('returns empty results for unmatched query', function (): void {
    $results = Route::search('NonExistentRoute')->get();

    expect($results)->toBeEmpty();
});

it('filters routes by is_active', function (): void {
    $results = Route::search('')
        ->where('is_active', true)
        ->get();

    expect($results)->toHaveCount(2);
});

it('filters routes by tenant_id', function (): void {
    $results = Route::search('')
        ->where('tenant_id', $this->tenant->id)
        ->get();

    expect($results)->toHaveCount(3);
});

it('performs empty search returning all routes', function (): void {
    $results = Route::search('')->get();

    expect($results)->toHaveCount(3);
});
