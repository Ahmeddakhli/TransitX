<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\Time\LocalDay;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Per-user reporting timezone.
 *
 * The application runs in UTC and stores UTC, and none of that changes. What
 * changes is how a *calendar day* is decided: "today" is a property of an
 * instant and a place, and until now every user got the UTC day.
 *
 * For an Egyptian operator at UTC+2/+3 that made every dashboard report
 * yesterday's figures for the first two to three hours of each local day, and
 * the correct ones for the other twenty-one. That intermittence is what made it
 * hard to diagnose: the numbers looked unreliable rather than offset.
 *
 * The rule pinned here: effective timezone = the user's own, or
 * `config('app.default_user_timezone')`, which ships as Africa/Cairo.
 */
beforeEach(function (): void {
    $this->localDay = app(LocalDay::class);
});

// ─── Resolving the effective timezone ───────────────────────────────────────

it('falls back to Africa/Cairo when the user has expressed no preference', function (): void {
    $user = User::factory()->create(['timezone' => null]);

    expect($this->localDay->timezoneFor($user))->toBe('Africa/Cairo')
        ->and($user->effectiveTimezone())->toBe('Africa/Cairo');
});

it('ships Africa/Cairo as the configured default', function (): void {
    expect(config('app.default_user_timezone'))->toBe('Africa/Cairo');
});

it('leaves the application timezone as UTC', function (): void {
    // Stored timestamps must not move. Changing app.timezone would reinterpret
    // every existing row at once — a silent rewrite of history.
    expect(config('app.timezone'))->toBe('UTC');
});

it('uses the user own timezone when they have one', function (string $zone): void {
    $user = User::factory()->create(['timezone' => $zone]);

    expect($user->effectiveTimezone())->toBe($zone);
})->with(['Africa/Cairo', 'Asia/Riyadh', 'Europe/London', 'UTC']);

it('ignores a stored timezone that is not a real identifier', function (): void {
    // Zones are renamed and retired, so a stored value can go stale. Passing an
    // unknown one to Carbon throws inside whatever page is rendering; falling
    // back is the only safe answer.
    $user = User::factory()->create(['timezone' => 'Mars/Olympus_Mons']);

    expect($user->effectiveTimezone())->toBe('Africa/Cairo');
});

it('falls back to Cairo even when the configured default is nonsense', function (): void {
    config()->set('app.default_user_timezone', 'Not/AZone');

    expect($this->localDay->timezoneFor(User::factory()->create(['timezone' => null])))
        ->toBe('Africa/Cairo');
});

it('resolves the signed-in user when none is passed', function (): void {
    $user = User::factory()->create(['timezone' => 'Europe/London']);

    $this->actingAs($user);

    expect($this->localDay->timezoneFor())->toBe('Europe/London');
});

it('falls back to the default when nobody is signed in', function (): void {
    // Queued jobs and console commands have no authenticated user, and must not
    // resolve one left over from whatever ran before.
    expect($this->localDay->timezoneFor())->toBe('Africa/Cairo');
});

// ─── The boundary that was actually wrong ───────────────────────────────────

it('gives Cairo tomorrow while UTC is still yesterday', function (): void {
    // 2026-09-18 23:30 UTC is 2026-09-19 01:30 in Cairo. This exact window —
    // local midnight to local 02:00 or 03:00 — is where every dashboard used to
    // report the previous day's figures.
    $this->travelTo(CarbonImmutable::parse('2026-09-18 23:30:00', 'UTC'));

    $cairo = User::factory()->create(['timezone' => 'Africa/Cairo']);
    $utc = User::factory()->create(['timezone' => 'UTC']);

    expect($this->localDay->todayString($cairo))->toBe('2026-09-19')
        ->and($this->localDay->todayString($utc))->toBe('2026-09-18');
});

it('puts one instant on the correct local date for each user', function (): void {
    // The same moment, four users, four correct answers.
    $this->travelTo(CarbonImmutable::parse('2026-09-18 23:30:00', 'UTC'));

    $expected = [
        'Africa/Cairo' => '2026-09-19',   // UTC+3 in September (DST)
        'Asia/Riyadh' => '2026-09-19',    // UTC+3, no DST
        'Europe/London' => '2026-09-19',  // UTC+1 in September (BST)
        'UTC' => '2026-09-18',
    ];

    foreach ($expected as $zone => $date) {
        $user = User::factory()->create(['timezone' => $zone]);

        expect($this->localDay->todayString($user))
            ->toBe($date, "{$zone} should read {$date}");
    }
});

it('agrees with UTC for the rest of the day', function (): void {
    // Stated so the finding is not overclaimed: the mismatch is a two-to-three
    // hour window, not an all-day error.
    $this->travelTo(CarbonImmutable::parse('2026-09-18 11:00:00', 'UTC'));

    $cairo = User::factory()->create(['timezone' => 'Africa/Cairo']);

    expect($this->localDay->todayString($cairo))->toBe('2026-09-18');
});

// ─── Day bounds ─────────────────────────────────────────────────────────────

it('bounds a Cairo day as the correct UTC half-open range', function (): void {
    $cairo = User::factory()->create(['timezone' => 'Africa/Cairo']);

    [$from, $until] = $this->localDay->boundsFor('2026-09-19', $cairo);

    // September: Egypt is on DST, UTC+3. Local midnight is 21:00 UTC the day
    // before.
    expect($from->toDateTimeString())->toBe('2026-09-18 21:00:00')
        ->and($until->toDateTimeString())->toBe('2026-09-19 21:00:00')
        ->and($from->timezoneName)->toBe('UTC');
});

it('bounds the same day differently for a user in another zone', function (): void {
    $london = User::factory()->create(['timezone' => 'Europe/London']);

    [$from, $until] = $this->localDay->boundsFor('2026-09-19', $london);

    // BST, UTC+1.
    expect($from->toDateTimeString())->toBe('2026-09-18 23:00:00')
        ->and($until->toDateTimeString())->toBe('2026-09-19 23:00:00');
});

it('is half-open, so an instant at the very end of a day still counts', function (): void {
    $cairo = User::factory()->create(['timezone' => 'Africa/Cairo']);

    [$from, $until] = $this->localDay->boundsFor('2026-09-19', $cairo);

    // 23:59:59.9 local. `<= 23:59:59` would drop it; `< tomorrow` does not.
    $lateSale = CarbonImmutable::parse('2026-09-19 23:59:59.900000', 'Africa/Cairo')->utc();

    expect($lateSale->greaterThanOrEqualTo($from))->toBeTrue()
        ->and($lateSale->lessThan($until))->toBeTrue();
});

it('excludes the first instant of the next day', function (): void {
    $cairo = User::factory()->create(['timezone' => 'Africa/Cairo']);

    [, $until] = $this->localDay->boundsFor('2026-09-19', $cairo);

    $justAfter = CarbonImmutable::parse('2026-09-20 00:00:00', 'Africa/Cairo')->utc();

    expect($justAfter->lessThan($until))->toBeFalse();
});

// ─── Daylight saving ────────────────────────────────────────────────────────

it('handles a DST day that is not 24 hours long', function (): void {
    // Egypt reintroduced DST in 2023, so this is live here, not theoretical.
    // The clocks go forward on the last Friday of April, making that local day
    // 23 hours long. Adding 86400 seconds would overshoot into the next day;
    // adding a calendar day to a zoned start does not.
    $cairo = User::factory()->create(['timezone' => 'Africa/Cairo']);

    [$from, $until] = $this->localDay->boundsFor('2026-04-24', $cairo);

    // Carbon 3 returns a float here.
    $hours = (int) $from->diffInHours($until);

    expect($hours)->toBeIn([23, 24, 25])
        ->and($until->greaterThan($from))->toBeTrue();
});

it('handles the London spring-forward day the same way', function (): void {
    $london = User::factory()->create(['timezone' => 'Europe/London']);

    // 29 March 2026: BST begins, so the local day is 23 hours.
    [$from, $until] = $this->localDay->boundsFor('2026-03-29', $london);

    expect((int) $from->diffInHours($until))->toBe(23);
});

it('handles the London autumn-back day, which is 25 hours', function (): void {
    $london = User::factory()->create(['timezone' => 'Europe/London']);

    // 25 October 2026: BST ends.
    [$from, $until] = $this->localDay->boundsFor('2026-10-25', $london);

    expect((int) $from->diffInHours($until))->toBe(25);
});

// ─── Ranges ─────────────────────────────────────────────────────────────────

it('treats the end of a range as an inclusive DAY, not an exclusive instant', function (): void {
    // The sibling bug, already fixed once elsewhere in this codebase: a
    // `whereBetween` with a bare end date silently drops the final day, because
    // '2026-09-19' parses as that day's midnight.
    $cairo = User::factory()->create(['timezone' => 'Africa/Cairo']);

    [$from, $until] = $this->localDay->boundsForRange('2026-09-17', '2026-09-19', $cairo);

    $lastMoment = CarbonImmutable::parse('2026-09-19 23:59:00', 'Africa/Cairo')->utc();

    expect($lastMoment->lessThan($until))->toBeTrue('the final day of the range was dropped')
        ->and($from->toDateTimeString())->toBe('2026-09-16 21:00:00');
});

// ─── Presentation ───────────────────────────────────────────────────────────

it('renders a stored UTC instant in the user zone without altering it', function (): void {
    $stored = CarbonImmutable::parse('2026-09-18 23:30:00', 'UTC');

    $cairo = User::factory()->create(['timezone' => 'Africa/Cairo']);
    $london = User::factory()->create(['timezone' => 'Europe/London']);

    expect($this->localDay->present($stored, $cairo))->toBe('2026-09-19 02:30')
        ->and($this->localDay->present($stored, $london))->toBe('2026-09-19 00:30')
        // The source instant is untouched.
        ->and($stored->toDateTimeString())->toBe('2026-09-18 23:30:00');
});
