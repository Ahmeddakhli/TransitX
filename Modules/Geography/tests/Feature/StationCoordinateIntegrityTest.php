<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Geography\Models\City;
use Modules\Geography\Models\Country;
use Modules\Geography\Models\Governorate;
use Modules\Geography\Models\Station;

/**
 * A station cannot be somewhere that does not exist.
 *
 * `Station::syncLocation()` keeps the `location` geography column in step with
 * `latitude`/`longitude`, and its docblock names the failure it was written to
 * prevent: "the map shows the new pin and proximity search uses the old one".
 *
 * Nothing validated the coordinate itself. The Filament form declared
 * `->numeric()` with no bounds, and `syncLocation()` wrapped its write in
 * `catch (\Throwable)` — intended for "the spatial column does not exist yet",
 * but it swallowed everything.
 *
 * Measured against PostgreSQL 16.4 / PostGIS 3.4.3: saving a station at
 * latitude 500 did not error and did not leave `location` null. PostGIS
 * normalised the point onto the sphere, so the row ended up with `latitude`
 * reading 500.0000000 and `location` sitting at latitude 40 — the map and the
 * proximity search pointing at two different places, silently and permanently.
 */
beforeEach(function (): void {
    $country = Country::query()->create([
        'name' => 'Egypt', 'iso2' => 'EG', 'iso3' => 'EGY', 'is_active' => true, 'sort_order' => 1,
    ]);
    $gov = Governorate::query()->create([
        'country_id' => $country->id, 'name' => 'Cairo', 'is_active' => true, 'sort_order' => 1,
    ]);
    $this->city = City::query()->create([
        'governorate_id' => $gov->id, 'name' => 'Cairo', 'is_active' => true, 'sort_order' => 1,
    ]);
    $this->n = 0;
});

function coordStation(array $attributes = []): Station
{
    return Station::query()->create(array_merge([
        'city_id' => test()->city->id,
        'name' => 'Station '.(++test()->n),
        'code' => 'ST-'.test()->n.'-'.random_int(1000, 9999),
        'type' => 'terminal',
        'is_active' => true,
        'sort_order' => 1,
    ], $attributes));
}

it('refuses a latitude beyond the poles', function (float $latitude): void {
    expect(fn () => coordStation(['latitude' => $latitude, 'longitude' => 31.2357]))
        ->toThrow(InvalidArgumentException::class);
})->with([90.000001, -90.000001, 500.0, -500.0, 91.0]);

it('refuses a longitude beyond the antimeridian', function (float $longitude): void {
    expect(fn () => coordStation(['latitude' => 30.0444, 'longitude' => $longitude]))
        ->toThrow(InvalidArgumentException::class);
})->with([180.000001, -180.000001, 181.0, 1000.0]);

it('accepts the exact boundaries', function (float $latitude, float $longitude): void {
    // -90/90 and -180/180 are real places, not errors.
    $station = coordStation(['latitude' => $latitude, 'longitude' => $longitude]);

    expect((float) $station->fresh()->latitude)->toBe($latitude);
})->with([
    [90.0, 180.0],
    [-90.0, -180.0],
    [0.0, 0.0],
]);

it('still accepts a station with no coordinates at all', function (): void {
    // Most fixtures and plenty of real stations carry no position yet.
    $station = coordStation();

    expect($station->fresh()->latitude)->toBeNull();
});

it('refuses to move an existing station somewhere impossible', function (): void {
    $station = coordStation(['latitude' => 30.0444, 'longitude' => 31.2357]);

    expect(fn () => $station->update(['latitude' => 500.0]))
        ->toThrow(InvalidArgumentException::class);

    expect((float) $station->fresh()->latitude)->toBe(30.0444);
});

it('keeps the spatial point and the columns describing the same place', function (): void {
    // The invariant the whole column exists to hold. On PostGIS an
    // out-of-range latitude is normalised rather than rejected, so without the
    // guard above this is exactly where the two representations diverged.
    $station = coordStation(['latitude' => 30.0444, 'longitude' => 31.2357]);

    $row = DB::selectOne(
        'SELECT ST_Y(location::geometry) AS lat, ST_X(location::geometry) AS lng FROM stations WHERE id = ?',
        [$station->id],
    );

    expect(round((float) $row->lat, 4))->toBe(30.0444)
        ->and(round((float) $row->lng, 4))->toBe(31.2357);
})->skip(
    // Never skipped when REQUIRE_POSTGIS is set: CI's PostgreSQL job sets it so
    // that a skip here fails the build instead of passing quietly. Matches the
    // guard in StationSpatialTest.
    fn (): bool => DB::getDriverName() !== 'pgsql'
        && ! filter_var(env('REQUIRE_POSTGIS', false), FILTER_VALIDATE_BOOL),
    'Needs PostgreSQL + PostGIS. See docs/postgis.md to run the spatial suite.',
);
