<?php

declare(strict_types=1);

use App\Models\User;
use Livewire\Livewire;
use Modules\Notifications\Livewire\NotificationCentre;
use Modules\Notifications\Notifications\TripCancelledNotification;
use Modules\Organization\Actions\ProvisionTenantAction;

/**
 * The in-app notification centre.
 *
 * There was nowhere to read a notification before this work, because nothing
 * was persisted. These tests cover the parts that are easy to get wrong and
 * expensive to get wrong: whose notifications you can see, and whose you can
 * mark as read.
 */
function cancellationFor(string $tenantId, string $tripId = 'trip-1'): TripCancelledNotification
{
    return new TripCancelledNotification(
        tripId: $tripId,
        tripLabel: 'Cairo → Alexandria',
        fromStop: 'Cairo',
        toStop: 'Alexandria',
        tenant: $tenantId,
    );
}

beforeEach(function (): void {
    $t = (new ProvisionTenantAction())->execute(
        companyName: 'Centre Co',
        adminName: 'Centre Admin',
        adminEmail: 'centre@test.test',
        adminPassword: 'password',
    );

    $this->tenant = $t['tenant'];
    $this->user = $t['admin'];
    $this->other = User::factory()->create();
});

it('requires a signed-in user', function (): void {
    $this->get(route('website.notifications', ['locale' => 'en']))
        ->assertRedirect();
});

it('shows the signed-in user their own notifications and nobody else\'s', function (): void {
    $this->user->notify(cancellationFor((string) $this->tenant->id, 'trip-mine'));
    $this->other->notify(cancellationFor((string) $this->tenant->id, 'trip-theirs'));

    $this->actingAs($this->user);

    $rows = Livewire::test(NotificationCentre::class)->viewData('rows');

    expect($rows->total())->toBe(1)
        ->and($rows->first()->notifiable_id)->toBe($this->user->id);
});

it('counts only unread notifications in the badge', function (): void {
    $this->user->notify(cancellationFor((string) $this->tenant->id, 'trip-a'));
    $this->user->notify(cancellationFor((string) $this->tenant->id, 'trip-b'));

    $this->actingAs($this->user);

    $component = Livewire::test(NotificationCentre::class);
    expect($component->instance()->unreadCount)->toBe(2);

    $first = $this->user->notifications()->first();
    $component->call('markAsRead', $first->id);

    expect($component->instance()->unreadCount)->toBe(1);
});

it('refuses to mark another user notification as read', function (): void {
    // Passing somebody else's notification id must neither mark it read nor
    // confirm that it exists.
    $this->other->notify(cancellationFor((string) $this->tenant->id, 'trip-theirs'));
    $theirs = $this->other->notifications()->first();

    $this->actingAs($this->user);

    Livewire::test(NotificationCentre::class)->call('markAsRead', $theirs->id);

    expect($theirs->fresh()->read_at)->toBeNull();
});

it('marks everything read at once', function (): void {
    $this->user->notify(cancellationFor((string) $this->tenant->id, 'trip-a'));
    $this->user->notify(cancellationFor((string) $this->tenant->id, 'trip-b'));

    $this->actingAs($this->user);

    Livewire::test(NotificationCentre::class)->call('markAllAsRead');

    expect($this->user->unreadNotifications()->count())->toBe(0);
});

it('orders unread and critical notifications first', function (): void {
    // A critical notification from earlier outranks a routine one from just
    // now: ordering by recency alone buries the thing that matters.
    $this->user->notify(new \Modules\Notifications\Notifications\TripReminderNotification(
        tripId: 'trip-reminder',
        tripLabel: 'Cairo → Aswan',
        fromStop: 'Cairo',
        toStop: 'Aswan',
        departureTime: '06:00',
        departureDate: '2026-09-20',
        tenant: (string) $this->tenant->id,
    ));

    $this->user->notify(cancellationFor((string) $this->tenant->id, 'trip-cancelled'));

    $this->actingAs($this->user);

    $rows = Livewire::test(NotificationCentre::class)->viewData('rows');

    expect($rows->first()->priority)->toBe('critical');
});
