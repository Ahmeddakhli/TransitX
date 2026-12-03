<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Booking\Actions\ScanBoardingPassAction;
use Modules\Booking\Models\Booking;
use Modules\Booking\Models\PaymentInstallment;
use Modules\Booking\Services\BookingQrCredential;
use Modules\Website\Livewire\TripDriverDashboard;

function driverForFixture(array $fixture): User
{
    $driver = $fixture['trip']->driver;

    if (is_string($driver->user_id) && $driver->user_id !== '') {
        return User::query()->findOrFail($driver->user_id);
    }

    $actor = User::query()->create([
        'name' => 'Assigned Boarding Driver',
        'email' => 'assigned-driver-'.str()->uuid().'@test.test',
        'password' => bcrypt('password'),
    ]);

    $driver->update(['user_id' => $actor->id]);

    return $actor;
}

function scan(array $fixture, string $code, bool $cash = false, ?User $actor = null, bool $manualReference = false): array
{
    if (! $manualReference && preg_match('/^TX-BK-\d{8}-\d{4}$/i', trim($code)) === 1) {
        $manualReference = true;
    }

    $actor ??= driverForFixture($fixture);

    return app(ScanBoardingPassAction::class)->execute($fixture['trip']->id, $code, $cash, $actor, $manualReference);
}

function payLaterBooking(array $fixture): Booking
{
    $trip = $fixture['trip'];

    return app(\Modules\Booking\Actions\CreateBookingAction::class)->execute(
        tripId: $trip->id,
        passengerId: $fixture['passenger']->id,
        seatId: $fixture['seat']->id,
        pickupStopId: $trip->tripStops->firstWhere('sequence_order', 1)->id,
        dropoffStopId: $trip->tripStops->firstWhere('sequence_order', 2)->id,
        fromStopSequence: 1,
        toStopSequence: 2,
        paymentMethod: 'pay_later',
    );
}

it('boards on the first scan and records the drop-off on the second', function (): void {
    $fixture = tenantBookingFixture('scan');
    $booking = bookFixtureSeat($fixture);
    expect($booking->status->value)->toBe('confirmed');

    // The QR on the e-ticket carries the base64 JSON payload.
    expect(scan($fixture, $booking->qr_code)['outcome'])->toBe(ScanBoardingPassAction::BOARDED)
        ->and($booking->fresh()->boarded_at)->not->toBeNull();

    expect(scan($fixture, $booking->qr_code)['outcome'])->toBe(ScanBoardingPassAction::ALREADY_BOARDED)
        ->and($booking->fresh()->status->value)->toBe('boarded');

    expect(app(ScanBoardingPassAction::class)->alight($fixture['trip']->id, $booking->id, driverForFixture($fixture))['outcome'])
        ->toBe(ScanBoardingPassAction::ALIGHTED)
        ->and($booking->fresh()->status->value)->toBe('completed')
        ->and($booking->fresh()->completed_at)->not->toBeNull();

    expect(app(ScanBoardingPassAction::class)->alight($fixture['trip']->id, $booking->id, driverForFixture($fixture))['outcome'])
        ->toBe(ScanBoardingPassAction::ALREADY_COMPLETED);
});

it('accepts a reference typed in lower case', function (): void {
    $fixture = tenantBookingFixture('lower');
    $booking = bookFixtureSeat($fixture);

    expect(scan($fixture, strtolower((string) $booking->reference_number))['outcome'])->toBe(ScanBoardingPassAction::BOARDED);
});

it('stops a pay-on-boarding passenger until the driver confirms the cash', function (): void {
    $fixture = tenantBookingFixture('cash');
    $booking = payLaterBooking($fixture);

    $due = scan($fixture, $booking->reference_number);
    expect($due['outcome'])->toBe(ScanBoardingPassAction::PAYMENT_DUE)
        ->and($booking->fresh()->status->value)->toBe('pending');

    expect(scan($fixture, $booking->reference_number, cash: true)['outcome'])->toBe(ScanBoardingPassAction::BOARDED);

    $fresh = $booking->fresh();
    expect($fresh->status->value)->toBe('boarded')
        ->and($fresh->paid_amount)->toBe($fresh->total_amount)
        // Paid now, so the expiry sweep must not cancel it.
        ->and($fresh->pay_later_expires_at)->toBeNull();
});

it('does not let the driver bypass operator confirmation by collecting cash', function (): void {
    $fixture = tenantBookingFixture('opwait');
    $trip = $fixture['trip'];

    $booking = app(\Modules\Booking\Actions\CreateBookingAction::class)->execute(
        tripId: $trip->id,
        passengerId: $fixture['passenger']->id,
        seatId: $fixture['seat']->id,
        pickupStopId: $trip->tripStops->firstWhere('sequence_order', 1)->id,
        dropoffStopId: $trip->tripStops->firstWhere('sequence_order', 2)->id,
        fromStopSequence: 1,
        toStopSequence: 2,
        paymentMethod: 'operator_cash',
    );

    $result = scan($fixture, $booking->reference_number, cash: true);

    expect($result['outcome'])->toBe(ScanBoardingPassAction::OPERATOR_CONFIRMATION_PENDING)
        ->and($booking->fresh()->status->value)->toBe('pending')
        ->and($booking->fresh()->paid_amount)->toBe(0)
        ->and($booking->fresh()->qr_code)->toBe('');
});

it('collects operator cash only after acceptance and records one receipt before boarding', function (): void {
    $fixture = tenantBookingFixture('opcash');
    $trip = $fixture['trip'];
    $booking = app(\Modules\Booking\Actions\CreateBookingAction::class)->execute(
        tripId: $trip->id,
        passengerId: $fixture['passenger']->id,
        seatId: $fixture['seat']->id,
        pickupStopId: $trip->tripStops->firstWhere('sequence_order', 1)->id,
        dropoffStopId: $trip->tripStops->firstWhere('sequence_order', 2)->id,
        fromStopSequence: 1,
        toStopSequence: 2,
        paymentMethod: 'operator_cash',
    );

    $booking->operator_confirmation_status = 'accepted';
    $booking->transitionStatus(\Modules\Booking\Enums\BookingStatus::Confirmed);
    $booking->payment_collection_status = 'due';
    $booking->save();

    $driverUser = User::query()->create([
        'name' => 'Assigned Cash Driver',
        'email' => 'cash-driver-'.str()->uuid().'@test.test',
        'password' => bcrypt('password'),
    ]);
    $trip->driver->update(['user_id' => $driverUser->id]);

    expect(scan($fixture, $booking->reference_number, actor: $driverUser)['outcome'])
        ->toBe(ScanBoardingPassAction::PAYMENT_DUE)
        ->and($booking->fresh()->status->value)->toBe('confirmed')
        ->and($booking->fresh()->paid_amount)->toBe(0);

    expect(scan($fixture, $booking->reference_number, cash: true, actor: $driverUser)['outcome'])
        ->toBe(ScanBoardingPassAction::BOARDED);

    $fresh = $booking->fresh();
    expect($fresh->status->value)->toBe('boarded')
        ->and($fresh->paid_amount)->toBe($fresh->total_amount)
        ->and($fresh->payment_collection_status)->toBe('paid')
        ->and(PaymentInstallment::query()->where('booking_id', $booking->id)->count())->toBe(1)
        ->and(PaymentInstallment::query()->where('booking_id', $booking->id)->value('received_by'))->toBe($driverUser->id);

    expect(scan($fixture, $booking->reference_number, cash: true, actor: $driverUser)['outcome'])
        ->toBe(ScanBoardingPassAction::ALREADY_BOARDED)
        ->and(PaymentInstallment::query()->where('booking_id', $booking->id)->count())->toBe(1);
});

it('does not board a ticket for another trip', function (): void {
    $alpha = tenantBookingFixture('alpha');
    $beta = tenantBookingFixture('beta');
    $foreign = bookFixtureSeat($beta);

    expect(scan($alpha, $foreign->qr_code)['outcome'])->toBe(ScanBoardingPassAction::NOT_FOUND)
        ->and($foreign->fresh()->status->value)->toBe('confirmed');
});

it('refuses a cancelled ticket and an unreadable code', function (): void {
    $fixture = tenantBookingFixture('cancel');
    $booking = bookFixtureSeat($fixture);
    Booking::query()->withoutGlobalScopes()->whereKey($booking->id)->update(['status' => 'cancelled']);

    expect(scan($fixture, $booking->reference_number)['outcome'])->toBe(ScanBoardingPassAction::NOT_TRAVELLING)
        ->and(scan($fixture, '   ')['outcome'])->toBe(ScanBoardingPassAction::NOT_FOUND);
});

it('lets the assigned driver scan from the console and shows the money', function (): void {
    $fixture = tenantBookingFixture('console');
    $paid = bookFixtureSeat($fixture);
    $owed = payLaterBooking(array_merge($fixture, [
        'seat' => $fixture['trip']->vehicle->seats()->where('id', '!=', $paid->seat_id)->first(),
    ]));

    $driverUser = User::query()->create(['name' => 'Driver', 'email' => 'drv@test.test', 'password' => bcrypt('password')]);
    $fixture['trip']->driver->update(['user_id' => $driverUser->id]);

    $component = Livewire::actingAs($driverUser)->test(TripDriverDashboard::class, ['tripId' => $fixture['trip']->id]);

    expect($component->get('summary'))
        ->toMatchArray([
            'booked' => 2,
            'online_count' => 1,
            'online_amount' => $paid->total_amount,
            'due_count' => 1,
            'due_amount' => $owed->total_amount,
            'boarded' => 0,
        ]);

    $component->call('scan', $paid->qr_code)
        ->assertSet('scanResult.outcome', 'boarded')
        ->assertSet('summary.boarded', 1);

    $component->call('alight', $paid->id)
        ->assertSet('scanResult.outcome', 'alighted')
        ->assertSet('summary.alighted', 1);

    $component->call('scan', $owed->reference_number, true, true)
        ->assertSet('scanResult.outcome', 'boarded')
        ->assertSet('summary.due_count', 0)
        ->assertSet('summary.collected_amount', $owed->total_amount);
});

it('does not let another user scan through the console', function (): void {
    $fixture = tenantBookingFixture('intruder');

    Livewire::actingAs($fixture['user'])
        ->test(TripDriverDashboard::class, ['tripId' => $fixture['trip']->id])
        ->assertForbidden();
});

it('rejects unsigned operator cash QR payloads and accepts only the signed booking credential', function (): void {
    $fixture = tenantBookingFixture('signed-operator-qr');
    $booking = app(\Modules\Booking\Actions\CreateBookingAction::class)->execute(
        tripId: $fixture['trip']->id,
        passengerId: $fixture['passenger']->id,
        seatId: $fixture['seat']->id,
        pickupStopId: $fixture['trip']->tripStops->firstWhere('sequence_order', 1)->id,
        dropoffStopId: $fixture['trip']->tripStops->firstWhere('sequence_order', 2)->id,
        fromStopSequence: 1,
        toStopSequence: 2,
        paymentMethod: 'operator_cash',
    );

    $booking->operator_confirmation_status = 'accepted';
    $booking->payment_collection_status = 'paid';
    $booking->paid_amount = $booking->total_amount;
    $booking->transitionStatus(\Modules\Booking\Enums\BookingStatus::Confirmed);
    $booking->qr_code = base64_encode((string) json_encode(['ref' => $booking->reference_number]));
    $booking->save();

    expect(scan($fixture, $booking->qr_code)['outcome'])->toBe(ScanBoardingPassAction::NOT_FOUND)
        ->and($booking->fresh()->status->value)->toBe('confirmed');

    $credential = app(BookingQrCredential::class);
    $signedQr = $credential->issue($booking);
    $booking->save();

    $position = intdiv(strlen($signedQr), 2);
    $replacement = $signedQr[$position] === 'A' ? 'B' : 'A';
    $tampered = substr($signedQr, 0, $position).$replacement.substr($signedQr, $position + 1);

    expect(scan($fixture, $tampered)['outcome'])->toBe(ScanBoardingPassAction::NOT_FOUND)
        ->and($booking->fresh()->status->value)->toBe('confirmed');

    expect(scan($fixture, $signedQr)['outcome'])->toBe(ScanBoardingPassAction::BOARDED)
        ->and($booking->fresh()->status->value)->toBe('boarded');
});

it('records an audit entry when a driver manually confirms a typed reference', function (): void {
    $fixture = tenantBookingFixture('manual-reference-audit');
    $booking = bookFixtureSeat($fixture);

    expect(scan($fixture, $booking->reference_number)['outcome'])->toBe(ScanBoardingPassAction::BOARDED)
        ->and(DB::table('booking_manual_boarding_logs')->where('booking_id', $booking->id)->count())->toBe(1)
        ->and(DB::table('booking_manual_boarding_logs')->where('booking_id', $booking->id)->value('actor_user_id'))->not->toBeNull();
});

it('rejects a revoked signed QR credential', function (): void {
    $fixture = tenantBookingFixture('revoked-qr');
    $booking = bookFixtureSeat($fixture);
    $credential = app(BookingQrCredential::class);
    $qr = $booking->qr_code;

    $credential->revoke($booking);
    $fresh = $booking->fresh();

    expect($credential->verifyForBooking($qr, $fresh))->toBeFalse()
        ->and(scan($fixture, $qr)['outcome'])->toBe(ScanBoardingPassAction::NOT_FOUND)
        ->and($fresh->status->value)->toBe('confirmed');
});

it('rejects unsigned legacy QR payloads for newly issued wallet tickets', function (): void {
    $fixture = tenantBookingFixture('unsigned-new-wallet-qr');
    $booking = bookFixtureSeat($fixture);
    $unsigned = base64_encode((string) json_encode(['ref' => $booking->reference_number]));

    expect($booking->qr_credential_hash)->not->toBeNull()
        ->and(scan($fixture, $unsigned)['outcome'])->toBe(ScanBoardingPassAction::NOT_FOUND)
        ->and(scan($fixture, $booking->qr_code)['outcome'])->toBe(ScanBoardingPassAction::BOARDED);
});

it('refuses direct board and alight actions from a user who is not the assigned driver', function (): void {
    $fixture = tenantBookingFixture('wrong-driver-action');
    $booking = bookFixtureSeat($fixture);
    $intruder = User::query()->create([
        'name' => 'Unassigned User',
        'email' => 'unassigned-'.str()->uuid().'@test.test',
        'password' => bcrypt('password'),
    ]);

    expect(fn () => app(ScanBoardingPassAction::class)->execute(
        $fixture['trip']->id,
        $booking->qr_code,
        false,
        $intruder,
    ))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);

    $assigned = driverForFixture($fixture);
    expect(scan($fixture, $booking->qr_code, actor: $assigned)['outcome'])->toBe(ScanBoardingPassAction::BOARDED);

    expect(fn () => app(ScanBoardingPassAction::class)->alight(
        $fixture['trip']->id,
        $booking->id,
        $intruder,
    ))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class)
        ->and($booking->fresh()->status->value)->toBe('boarded');
});
