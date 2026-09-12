<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Notifications\Channels\SmsChannel;
use Modules\Notifications\Notifications\TripCancelledNotification;
use Modules\Notifications\Services\Sms\SmsProvider;
use Modules\Notifications\Support\DeliveryRecorder;
use Modules\Organization\Actions\ProvisionTenantAction;

/**
 * What happens when delivery goes wrong.
 *
 * The original channels logged their failures and returned, so the queue job
 * completed successfully, Laravel never retried, and the notification was lost
 * with a log line as its only trace. These tests pin the opposite behaviour:
 * a failure is recorded, and it is raised so the queue can retry it.
 */
beforeEach(function (): void {
    $t = (new ProvisionTenantAction())->execute(
        companyName: 'Reliability Co',
        adminName: 'Rel Admin',
        adminEmail: 'reliability@test.test',
        adminPassword: 'password',
    );

    $this->tenant = $t['tenant'];
    $this->user = $t['admin'];
    $this->user->forceFill(['phone' => '+201009998888'])->save();

    $this->notification = new TripCancelledNotification(
        tripId: 'rel-trip-1',
        tripLabel: 'Cairo → Luxor',
        fromStop: 'Cairo',
        toStop: 'Luxor',
        tenant: (string) $this->tenant->id,
    );
});

/**
 * Bind an SMS provider whose send() always fails.
 */
function failingSmsProvider(string $error = 'provider timeout'): void
{
    app()->bind(SmsProvider::class, fn () => new class ($error) implements SmsProvider {
        public function __construct(private string $error)
        {
        }

        public function send(string $to, string $message, array $options = []): array
        {
            return ['success' => false, 'error' => $this->error];
        }

        public function name(): string
        {
            return 'failing-test-provider';
        }
    });
}

it('raises a delivery failure so the queue retries instead of losing it', function (): void {
    failingSmsProvider();

    // Previously this logged and returned, so the job "succeeded" and the
    // notification was never retried and never seen again.
    expect(fn () => app(SmsChannel::class)->send($this->user, $this->notification))
        ->toThrow(RuntimeException::class);
});

it('records the failure so somebody can find out what happened', function (): void {
    failingSmsProvider('carrier rejected');

    try {
        app(SmsChannel::class)->send($this->user, $this->notification);
    } catch (RuntimeException) {
        // expected
    }

    $log = DB::table('notification_deliveries')->first();

    expect($log)->not->toBeNull('the delivery log is still never written')
        ->and($log->channel)->toBe('sms')
        ->and($log->status)->toBe('failed')
        ->and($log->error_message)->toContain('carrier rejected')
        ->and($log->tenant_id)->toBe((string) $this->tenant->id);
});

it('never writes a subscriber phone number into the delivery log', function (): void {
    // This channel used to log the full number on every failure, which turns
    // an error log into a list of customer phone numbers.
    failingSmsProvider();

    try {
        app(SmsChannel::class)->send($this->user, $this->notification);
    } catch (RuntimeException) {
        // expected
    }

    $log = DB::table('notification_deliveries')->first();
    $serialised = json_encode($log);

    expect($serialised)->not->toContain('+201009998888')
        ->and($serialised)->toContain('***8888');
});

it('masks a phone number down to its last four digits', function (): void {
    expect(DeliveryRecorder::maskPhone('+201009998888'))->toBe('***8888')
        ->and(DeliveryRecorder::maskPhone(null))->toBe('')
        ->and(DeliveryRecorder::maskPhone(''))->toBe('');
});

it('queues notifications rather than blocking the request that caused them', function (): void {
    // Booking creation must not wait on an SMS provider.
    Queue::fake();

    $this->user->notify($this->notification);

    Queue::assertPushed(\Illuminate\Notifications\SendQueuedNotifications::class, function ($job): bool {
        return $job->queue === 'notifications';
    });
});

it('keeps a retried notification to a single database row', function (): void {
    // The realistic retry: the same notification instance delivered more than
    // once because the job died before being marked complete.
    $other = User::factory()->create();

    foreach (range(1, 5) as $ignored) {
        $this->user->notify($this->notification);
    }

    $other->notify($this->notification);

    expect(DB::table('notifications')->where('notifiable_id', $this->user->id)->count())->toBe(1)
        ->and(DB::table('notifications')->count())->toBe(2);
});
