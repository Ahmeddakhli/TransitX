<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Schedule;
use Modules\Booking\Jobs\CancelExpiredPayLaterJob;
use Modules\Booking\Jobs\HoldExpiryJob;

/**
 * Both jobs were implemented and unit-tested but never scheduled, so in a real
 * deployment neither ever ran. CancelExpiredPayLaterJob not running is the
 * serious one: SeatAvailabilityService counts any non-cancelled booking as
 * sold, so an unpaid expired pay-later booking held its seat forever (SC-016).
 */

/**
 * @return list<string>
 */
function scheduledJobDescriptions(): array
{
    return collect(app(Schedule::class)->events())
        ->map(fn ($event): string => $event->getSummaryForDisplay())
        ->all();
}

it('schedules the pay-later cancellation job', function (): void {
    expect(scheduledJobDescriptions())->toContain(CancelExpiredPayLaterJob::class);
});

it('schedules the seat hold expiry job', function (): void {
    expect(scheduledJobDescriptions())->toContain(HoldExpiryJob::class);
});

it('runs the expiry jobs often enough to meet the one-minute targets', function (): void {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn ($event): bool => in_array(
            $event->getSummaryForDisplay(),
            [CancelExpiredPayLaterJob::class, HoldExpiryJob::class],
            true,
        ));

    expect($events)->toHaveCount(2);

    // SC-015 and SC-016 both require action within 60 seconds of expiry.
    $events->each(fn ($event) => expect($event->expression)->toBe('* * * * *'));
});

// analytics:aggregate-daily was registered in routes/console.php AND by
// AnalyticsServiceProvider, so it ran twice every night.
it('schedules every task exactly once', function (): void {
    $summaries = scheduledJobDescriptions();

    expect(array_values(array_diff_assoc($summaries, array_unique($summaries))))->toBe([]);
});

it('schedules the fleet document expiry check', function (): void {
    expect(collect(scheduledJobDescriptions())->contains(
        fn (string $summary): bool => str_contains($summary, 'fleet:check-expiring-documents'),
    ))->toBeTrue();
});
