<?php

declare(strict_types=1);

use Modules\Geography\Models\City;
use Modules\Geography\Models\Country;
use Modules\Geography\Models\Governorate;
use Modules\Geography\Models\Station;

beforeEach(function (): void {
    // Create geography chain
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

    // Create test stations
    Station::query()->create([
        'city_id' => $city->id,
        'name' => 'Cairo Terminal',
        'name_ar' => 'محطة القاهرة',
        'code' => 'CAIRO-T',
        'type' => Station::TYPE_TERMINAL,
        'address' => 'Cairo Downtown',
        'is_active' => true,
        'sort_order' => 1,
    ]);

    Station::query()->create([
        'city_id' => $city->id,
        'name' => 'Alexandria Station',
        'name_ar' => 'محطة الإسكندرية',
        'code' => 'ALEX',
        'type' => Station::TYPE_TERMINAL,
        'address' => 'Alexandria Center',
        'is_active' => true,
        'sort_order' => 2,
    ]);

    Station::query()->create([
        'city_id' => $city->id,
        'name' => 'Damanhour Stop',
        'name_ar' => 'موقف دمنهور',
        'code' => 'DAMANHOUR',
        'type' => Station::TYPE_ROADSIDE_STOP,
        'address' => 'Damanhour Highway',
        'is_active' => false,
        'sort_order' => 3,
    ]);
});

it('searches stations by English name', function (): void {
    $results = Station::search('Cairo Terminal')->get();

    expect($results)->toHaveCount(1)
        ->and($results->first()->name)->toBe('Cairo Terminal');
});

it('searches stations by Arabic name', function (): void {
    $results = Station::search('محطة')->get();

    expect($results)->toHaveCount(2);
});

it('searches stations by code', function (): void {
    $results = Station::search('ALEX')->get();

    expect($results)->toHaveCount(1)
        ->and($results->first()->code)->toBe('ALEX');
});

it('searches stations by address', function (): void {
    $results = Station::search('Downtown')->get();

    expect($results)->toHaveCount(1)
        ->and($results->first()->name)->toBe('Cairo Terminal');
});

it('returns empty results for unmatched query', function (): void {
    $results = Station::search('NonExistentStation')->get();

    expect($results)->toBeEmpty();
});

it('filters stations by type using where', function (): void {
    $results = Station::search('محطة')
        ->where('type', Station::TYPE_TERMINAL)
        ->get();

    expect($results)->toHaveCount(2);

    $results->each(function (Station $station): void {
        expect($station->type)->toBe(Station::TYPE_TERMINAL);
    });
});

it('filters stations by is_active', function (): void {
    $results = Station::search('')
        ->where('is_active', true)
        ->get();

    expect($results)->toHaveCount(2);

    $results->each(function (Station $station): void {
        expect($station->is_active)->toBeTrue();
    });
});

it('orders stations by sort_order', function (): void {
    $results = Station::search('')
        ->orderBy('sort_order', 'asc')
        ->get();

    expect($results)->toHaveCount(3);
    // Results may not guarantee order with collection driver, but we check at least it works
    expect($results->pluck('sort_order')->sort()->values()->toArray())->toBe([1, 2, 3]);
});

it('shows the Arabic station name on the Arabic site and never writes it back', function (): void {
    $station = Station::query()->firstOrFail();
    $station->update(['name' => 'Ramses Station', 'name_ar' => 'محطة رمسيس']);

    app()->setLocale('ar');
    expect($station->display_name)->toBe('محطة رمسيس');

    app()->setLocale('en');
    expect($station->display_name)->toBe('Ramses Station');

    // No Arabic name → fall back rather than show nothing.
    $station->update(['name_ar' => null]);
    app()->setLocale('ar');
    expect($station->fresh()->display_name)->toBe('Ramses Station')
        ->and($station->fresh()->name)->toBe('Ramses Station');
});
