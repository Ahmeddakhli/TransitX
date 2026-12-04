<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Modules\Notifications\Enums\NotificationPriority;
use Modules\Notifications\Notifications\TripCancelledNotification;
use Modules\Notifications\Support\ChannelAvailability;
use Modules\Organization\Actions\ProvisionTenantAction;

/**
 * Delivery, not dispatch.
 *
 * Every pre-existing notification test asserts with `Notification::fake()`,
 * which intercepts before any channel executes. Those tests were all green
 * while three of the four notifications in the system reached nobody at all:
 * `fcm` needed a Firebase SDK that was never installed, and `sms` checked for
 * a `HasSmsPhone` notifiable that no model implemented, so both returned at
 * their first guard and reported success.
 *
 * These tests deliberately do NOT fake. They send for real and then look at
 * what actually landed.
 */
beforeEach(function (): void {
    $t = (new ProvisionTenantAction())->execute(
        companyName: 'Delivery Co',
        adminName: 'Aya Hassan',
        adminEmail: 'delivery@test.test',
        adminPassword: 'password',
    );

    $this->tenant = $t['tenant'];
    $this->user = $t['admin'];

    $this->notification = new TripCancelledNotification(
        tripId: '019f6a6d-dbbc-7000-8000-000000000001',
        tripLabel: 'Cairo → Alexandria',
        fromStop: 'Cairo Terminal',
        toStop: 'Alexandria Terminal',
        reason: 'Vehicle breakdown',
        refundStatus: 'Refund initiated',
        tenant: (string) $this->tenant->id,
    );
});

it('persists every notification to the database even when no external channel can deliver', function (): void {
    // Neither fcm nor sms is available in this environment, which is precisely
    // the condition under which the old system lost the notification entirely.
    $availability = app(ChannelAvailability::class);
    expect($availability->fcm())->toBeFalse()
        ->and($availability->sms())->toBeFalse();

    $this->user->notify($this->notification);

    $row = DB::table('notifications')->first();

    expect($row)->not->toBeNull('the notification vanished — nothing was persisted')
        ->and($row->notifiable_id)->toBe($this->user->id)
        ->and($row->priority)->toBe(NotificationPriority::Critical->value)
        ->and($row->tenant_id)->toBe((string) $this->tenant->id)
        ->and($row->read_at)->toBeNull();

    $data = json_decode($row->data, true);

    expect($data['title'])->not->toBeEmpty()
        ->and($data['body'])->toContain('Cairo → Alexandria')
        ->and($data['action_url'])->not->toBeNull('a notification with no next step is a dead end')
        ->and($data['type'])->toBe('TripCancelled');
});

it('drops a channel that cannot deliver instead of pretending it sent', function (): void {
    // via() must describe what will really happen. Listing 'sms' when nothing
    // can address the recipient is how this system reported success while
    // notifying nobody.
    expect($this->notification->via($this->user))->toBe(['database']);
});

it('does not notify twice when the queue retries the same job', function (): void {
    // A job that delivers and then dies before being marked complete is
    // retried. Without the dedupe key the passenger is told twice that their
    // trip is cancelled.
    $this->user->notify($this->notification);
    $this->user->notify($this->notification);
    $this->user->notify($this->notification);

    expect(DB::table('notifications')->count())->toBe(1);
});

it('still notifies a different passenger about the same cancellation', function (): void {
    // The dedupe key is (type, recipient, subject). Deduplicating on the trip
    // alone would silence everybody but the first passenger.
    $other = User::factory()->create();

    $this->user->notify($this->notification);
    $other->notify($this->notification);

    expect(DB::table('notifications')->count())->toBe(2);
});

it('writes the notification in the recipient own language, not the worker locale', function (): void {
    // users.locale existed from the first migration and nothing read it.
    // Laravel resolves __() at send time, so a queued notification used
    // whatever locale the worker booted with — Arabic, for everyone.
    app()->setLocale('ar');

    $english = User::factory()->create(['locale' => 'en']);
    $arabic = User::factory()->create(['locale' => 'ar']);

    NotificationFacade::send([$english, $arabic], $this->notification);

    $titles = DB::table('notifications')
        ->pluck('data', 'notifiable_id')
        ->map(fn (string $json): string => json_decode($json, true)['title']);

    expect($titles[$english->id])->toBe('Trip Cancelled')
        ->and($titles[$arabic->id])->toBe('تم إلغاء الرحلة');
});

it('leaves the surrounding transaction usable after suppressing a duplicate', function (): void {
    // The defect this pins was invisible on SQLite and broke three unrelated
    // tests on PostgreSQL. Catching the unique violation is not enough there:
    // a failed statement poisons the whole transaction, so every later query
    // fails with 25P02 until a rollback — the refund path died two queries
    // after a duplicate notification was correctly suppressed.
    //
    // Asserted by doing real work AFTER the duplicate, inside the same
    // transaction. On the broken code that follow-up query throws.
    $user = User::factory()->create();

    $send = fn () => NotificationFacade::send($user, new TripCancelledNotification(
        tripId: 'trip-dup-1',
        tripLabel: 'Cairo → Alexandria',
        fromStop: 'Cairo',
        toStop: 'Alexandria',
    ));

    DB::transaction(function () use ($send, $user): void {
        $send();
        $send(); // duplicate — suppressed by the dedupe key

        // The transaction must still be alive. This is the assertion that
        // fails on the unfixed code.
        expect(DB::table('notifications')->where('notifiable_id', $user->id)->count())->toBe(1);
    });

    expect(DB::table('notifications')->where('notifiable_id', $user->id)->count())->toBe(1);
});


it('keeps safe defaults when a booking notification is restored without its constructor', function (): void {
    $notification = (new \\ReflectionClass(\\Modules\\Notifications\\Notifications\\BookingCreatedNotification::class))
        ->newInstanceWithoutConstructor();

    expect($notification->icon())->toBe('heroicon-o-ticket')
        ->and($notification->actionLabel($this->user))->toBe('Find Ticket');
});
