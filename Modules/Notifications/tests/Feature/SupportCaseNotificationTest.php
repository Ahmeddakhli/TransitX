<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Booking\Models\BookingSupportCase;
use Modules\Identity\Enums\RoleName;
use Modules\Notifications\Notifications\SupportCaseActivityNotification;
use Modules\Notifications\Services\SupportCaseNotificationService;
use Modules\Organization\Models\Employee;

/**
 * @return list<array<string, mixed>>
 */
function supportCaseNotificationPayloads(User $user): array
{
    return DB::table('notifications')
        ->where('type', SupportCaseActivityNotification::class)
        ->where('notifiable_id', $user->getKey())
        ->orderBy('created_at')
        ->get()
        ->map(fn (object $row): array => json_decode($row->data, true, flags: JSON_THROW_ON_ERROR))
        ->all();
}

function supportCaseNotificationStaff(array $fixture, RoleName $role): User
{
    $user = User::factory()->create([
        'name' => 'Support Staff',
        'locale' => 'en',
    ]);

    Employee::query()->create([
        'tenant_id' => $fixture['tenant']->id,
        'branch_id' => $fixture['branch']->id,
        'user_id' => $user->getKey(),
        'title' => $role->value,
    ]);

    setPermissionsTeamId($fixture['tenant']->id);
    $user->assignRole($role->value);

    return $user;
}

function supportCaseNotificationFixture(array $fixture, \Modules\Booking\Models\Booking $booking): BookingSupportCase
{
    return BookingSupportCase::query()->create([
        'tenant_id' => $fixture['tenant']->id,
        'booking_id' => $booking->getKey(),
        'opened_by_user_id' => $fixture['user']->getKey(),
        'category' => 'refund',
        'subject' => 'Cash refund support request',
        'status' => 'open',
        'priority' => 'normal',
    ]);
}

it('notifies only counter staff belonging to the owning operator about passenger support activity', function (): void {
    $fixture = tenantBookingFixture('support-notice-owner');
    $booking = bookFixtureSeat($fixture);
    $case = supportCaseNotificationFixture($fixture, $booking);
    $dispatcher = supportCaseNotificationStaff($fixture, RoleName::Dispatcher);
    $accountant = supportCaseNotificationStaff($fixture, RoleName::Accountant);

    $foreign = tenantBookingFixture('support-notice-foreign');
    $foreignStaff = supportCaseNotificationStaff($foreign, RoleName::Dispatcher);

    app(SupportCaseNotificationService::class)->notifyOperatorStaff(
        $case,
        (string) $case->getKey(),
        'opened',
    );
    app(SupportCaseNotificationService::class)->notifyOperatorStaff(
        $case,
        'passenger-message-1',
        'passenger_reply',
    );

    $dispatcherNotices = supportCaseNotificationPayloads($dispatcher);
    $opened = collect($dispatcherNotices)->firstWhere('type', SupportCaseActivityNotification::notificationType());

    expect($opened)->not->toBeNull()
        ->and($opened['title'])->toBe('A passenger opened a support request')
        ->and($opened['body'])->toContain($booking->reference_number)
        ->and($opened['action_url'])->toContain('/company/'.$fixture['tenant']->slug.'/support-cases')
        ->and($opened['action_label'])->toBe('Review support cases')
        ->and($opened['meta']['recipient_kind'])->toBe('operator')
        ->and(count($dispatcherNotices))->toBe(2)
        ->and(supportCaseNotificationPayloads($accountant))->toBeEmpty()
        ->and(supportCaseNotificationPayloads($foreignStaff))->toBeEmpty()
        ->and(supportCaseNotificationPayloads($fixture['user']))->toBeEmpty();
});

it('notifies the passenger about operator replies and status changes with a booking-linked support URL', function (): void {
    $fixture = tenantBookingFixture('support-notice-passenger');
    $booking = bookFixtureSeat($fixture);
    $case = supportCaseNotificationFixture($fixture, $booking);
    $fixture['user']->forceFill(['locale' => 'en'])->save();

    $service = app(SupportCaseNotificationService::class);
    $service->notifyPassenger($case, 'operator-message-1', 'operator_reply');
    $service->notifyPassenger($case, 'status-log-1', 'status');

    $notices = supportCaseNotificationPayloads($fixture['user']);
    $reply = collect($notices)->firstWhere('meta.event_type', 'operator_reply');

    expect($reply)->not->toBeNull()
        ->and($reply['title'])->toBe('The transport operator replied to your support request')
        ->and($reply['body'])->toContain($booking->reference_number)
        ->and($reply['action_url'])->toContain('/en/my-trips/'.$booking->getKey().'/support')
        ->and($reply['action_label'])->toBe('View support request')
        ->and($reply['meta']['support_case_id'])->toBe((string) $case->getKey())
        ->and(count($notices))->toBe(2);

    $service->notifyPassenger($case, 'operator-message-1', 'operator_reply');

    expect(supportCaseNotificationPayloads($fixture['user']))->toHaveCount(2);
});
