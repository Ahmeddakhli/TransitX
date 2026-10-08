<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Modules\Operations\Enums\TripStatus;
use Modules\Operations\Events\TripStatusChanged;

test('TripStatusChanged event can be dispatched and constructed', function (): void {
    Event::fake();

    $event = new TripStatusChanged(
        tripId: '019f0000-0000-7000-8000-000000000001',
        tenantId: '019f0000-0000-7000-8000-000000000002',
        oldStatus: TripStatus::Scheduled,
        newStatus: TripStatus::InProgress,
        reason: 'Trip departed on time',
    );

    Event::dispatch($event);

    Event::assertDispatched(TripStatusChanged::class, function ($e): bool {
        return $e->tripId === '019f0000-0000-7000-8000-000000000001'
            && $e->tenantId === '019f0000-0000-7000-8000-000000000002'
            && $e->oldStatus === TripStatus::Scheduled
            && $e->newStatus === TripStatus::InProgress
            && $e->reason === 'Trip departed on time';
    });
});

test('TripStatusChanged event can be constructed without a reason', function (): void {
    $event = new TripStatusChanged(
        tripId: '019f0000-0000-7000-8000-000000000001',
        tenantId: '019f0000-0000-7000-8000-000000000002',
        oldStatus: TripStatus::Scheduled,
        newStatus: TripStatus::Cancelled,
    );

    expect($event->tripId)->toBe('019f0000-0000-7000-8000-000000000001')
        ->and($event->tenantId)->toBe('019f0000-0000-7000-8000-000000000002')
        ->and($event->oldStatus)->toBe(TripStatus::Scheduled)
        ->and($event->newStatus)->toBe(TripStatus::Cancelled)
        ->and($event->reason)->toBeNull();
});

test('TripStatus enum canTransitionTo returns correct results', function (): void {
    // Scheduled can go to Boarding, Cancelled, Delayed
    expect(TripStatus::Scheduled->canTransitionTo(TripStatus::Boarding))->toBeTrue()
        ->and(TripStatus::Scheduled->canTransitionTo(TripStatus::Cancelled))->toBeTrue()
        ->and(TripStatus::Scheduled->canTransitionTo(TripStatus::Delayed))->toBeTrue()
        ->and(TripStatus::Scheduled->canTransitionTo(TripStatus::Completed))->toBeFalse()
        ->and(TripStatus::Scheduled->canTransitionTo(TripStatus::InProgress))->toBeFalse();

    // Boarding can go to InProgress, Cancelled
    expect(TripStatus::Boarding->canTransitionTo(TripStatus::InProgress))->toBeTrue()
        ->and(TripStatus::Boarding->canTransitionTo(TripStatus::Cancelled))->toBeTrue()
        ->and(TripStatus::Boarding->canTransitionTo(TripStatus::Scheduled))->toBeFalse()
        ->and(TripStatus::Boarding->canTransitionTo(TripStatus::Delayed))->toBeFalse();

    // InProgress can go to Completed, Cancelled
    expect(TripStatus::InProgress->canTransitionTo(TripStatus::Completed))->toBeTrue()
        ->and(TripStatus::InProgress->canTransitionTo(TripStatus::Cancelled))->toBeTrue()
        ->and(TripStatus::InProgress->canTransitionTo(TripStatus::Boarding))->toBeFalse();

    // Delayed can go to Boarding, Cancelled, Scheduled
    expect(TripStatus::Delayed->canTransitionTo(TripStatus::Boarding))->toBeTrue()
        ->and(TripStatus::Delayed->canTransitionTo(TripStatus::Cancelled))->toBeTrue()
        ->and(TripStatus::Delayed->canTransitionTo(TripStatus::Scheduled))->toBeTrue()
        ->and(TripStatus::Delayed->canTransitionTo(TripStatus::Completed))->toBeFalse()
        ->and(TripStatus::Delayed->canTransitionTo(TripStatus::InProgress))->toBeFalse();
});

test('TripStatus enum label returns human-readable strings', function (): void {
    app()->setLocale('en');

    expect(TripStatus::Scheduled->label())->toBe('Scheduled')
        ->and(TripStatus::Boarding->label())->toBe('Boarding')
        ->and(TripStatus::InProgress->label())->toBe('In Progress')
        ->and(TripStatus::Completed->label())->toBe('Completed')
        ->and(TripStatus::Cancelled->label())->toBe('Cancelled')
        ->and(TripStatus::Delayed->label())->toBe('Delayed');

    // Display text: it follows the visitor's language.
    app()->setLocale('ar');
    expect(TripStatus::InProgress->label())->toBe('جارية');
});
