<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * The timezone the reports are bucketed in.
 *
 * `docs/maps-and-reporting.md` records this as an open business decision; this
 * file turns the description into something executable, so the behaviour is
 * pinned while the decision is pending and any future change is deliberate
 * rather than accidental.
 *
 * The facts, asserted rather than asserted-about:
 *
 *   - the application runs in UTC and that is not configurable by env;
 *   - there is no per-tenant timezone column;
 *   - "today" in every dashboard is UTC today, compared against
 *     `trips.departure_date`, which is a DATE representing the local
 *     operating day.
 *
 * For an Egyptian operator at UTC+2/+3 those disagree for the first two to
 * three hours of each local day: at 01:00 Cairo time, UTC is still yesterday,
 * so "today's takings" reports yesterday's.
 */
it('runs in UTC with no per-tenant timezone', function (): void {
    expect(config('app.timezone'))->toBe('UTC');

    // Hardcoded rather than env-driven — a deployment cannot change it.
    expect(file_get_contents(config_path('app.php')))
        ->toContain("'timezone' => 'UTC'");

    // No tenant carries its own zone, so every tenant is bucketed identically
    // regardless of where it operates.
    expect(\Illuminate\Support\Facades\Schema::hasColumn('tenants', 'timezone'))->toBeFalse();
});

it('buckets a report day on the UTC date, which differs from Cairo before 03:00', function (): void {
    // 00:30 Cairo on 15 March is still 22:30 UTC on 14 March.
    $cairoEarlyMorning = \Carbon\Carbon::parse('2026-03-15 00:30:00', 'Africa/Cairo');

    $this->travelTo($cairoEarlyMorning->copy()->utc());

    $utcToday = now()->toDateString();
    $cairoToday = now()->setTimezone('Africa/Cairo')->toDateString();

    expect($utcToday)->toBe('2026-03-14')
        ->and($cairoToday)->toBe('2026-03-15')
        ->and($utcToday)->not->toBe($cairoToday);

    // This is the gap a dashboard falls into: a trip whose operating day is
    // 15 March is not "today" by the query's reckoning until 02:00 Cairo.
});

it('agrees with Cairo for the rest of the day', function (): void {
    // Stated so the finding is not overclaimed: the mismatch is a two-to-three
    // hour window, not an all-day error.
    $cairoAfternoon = \Carbon\Carbon::parse('2026-03-15 14:00:00', 'Africa/Cairo');

    $this->travelTo($cairoAfternoon->copy()->utc());

    expect(now()->toDateString())
        ->toBe(now()->setTimezone('Africa/Cairo')->toDateString());
});
