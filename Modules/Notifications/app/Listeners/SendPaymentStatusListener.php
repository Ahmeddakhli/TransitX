<?php

declare(strict_types=1);

namespace Modules\Notifications\Listeners;

use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\Booking\Models\Passenger;
use Modules\Finance\Enums\PaymentStatus;
use Modules\Finance\Events\PaymentStatusChanged;
use Modules\Finance\Models\Payment;
use Modules\Notifications\Notifications\OperationsAlertNotification;
use Modules\Notifications\Notifications\RefundFailedNotification;
use Modules\Notifications\Notifications\WalletTopUpNotification;
use Modules\Notifications\Services\StaffRecipients;
use Modules\Organization\Models\Employee;

/**
 * Tells whoever owns the wallet what happened to their top-up.
 *
 * Only three transitions are worth a notification. A payment moving
 * Pending → Processing is an internal step the customer did not ask about, and
 * notifying on it would train people to ignore the ones that matter.
 */
class SendPaymentStatusListener implements ShouldQueue
{
    public ?string $queue = 'notifications';

    public function handle(PaymentStatusChanged $event): void
    {
        $isRefundFailure = $event->to === PaymentStatus::RefundFailed;
        $isRefundRequested = $event->to === PaymentStatus::RefundPending;

        if (! $event->isCapture() && ! $event->isFailure()
            && ! $event->isAwaitingCustomer() && ! $isRefundFailure
            && ! $isRefundRequested) {
            return;
        }

        $payment = Payment::withoutGlobalScopes()->find($event->paymentId);

        if ($payment === null) {
            return;
        }

        $owner = $this->walletOwner((string) $payment->wallet_id);

        if ($owner === null) {
            return;
        }

        if ($isRefundFailure) {
            $this->refundFailed($payment, $owner, $event);

            return;
        }

        if ($isRefundRequested) {
            $this->refundRequested($payment, $owner, $event);

            return;
        }

        Notification::send($owner['user'], new WalletTopUpNotification(
            paymentId: $payment->id,
            status: $event->to,
            amount: $event->amount,
            currency: $owner['currency'],
            tenant: $event->tenantId,
        ));
    }

    /**
     * A refund that did not reach the customer needs two audiences told two
     * different things, and neither can wait for the other to notice.
     *
     * The passenger is owed money they have not received. Finance staff are
     * the only people who can chase it, and RefundPaymentAction does not retry
     * a failed refund — so without this nobody finds out until the customer
     * complains.
     *
     * @param  array{user: User, currency: string}  $owner
     */
    private function refundFailed(Payment $payment, array $owner, PaymentStatusChanged $event): void
    {
        $amount = $payment->refunded_amount > 0 ? $payment->refunded_amount : $payment->amount;

        Notification::send($owner['user'], new RefundFailedNotification(
            paymentId: $payment->id,
            amount: $amount,
            currency: $owner['currency'],
            audience: RefundFailedNotification::AUDIENCE_PASSENGER,
            tenant: $event->tenantId,
        ));

        $staff = app(StaffRecipients::class)
            ->forTenant($event->tenantId, StaffRecipients::FINANCE);

        if ($staff->isEmpty()) {
            return;
        }

        // Staff get the reference because they need it to chase the provider;
        // the passenger's copy deliberately does not carry it.
        Notification::send($staff, new RefundFailedNotification(
            paymentId: $payment->id,
            amount: $amount,
            currency: $owner['currency'],
            audience: RefundFailedNotification::AUDIENCE_STAFF,
            reference: $payment->refund_reference,
            tenant: $event->tenantId,
        ));
    }

    /**
     * Resolve a wallet to the person who should hear about it.
     *
     * `wallets.owner_type` holds the bare strings 'passenger' and 'employee'
     * rather than class names, and no morph map is registered, so
     * `$wallet->owner()` cannot resolve it — Eloquent would try to instantiate
     * a class literally called `passenger`. The mapping is therefore explicit
     * here, and an unknown type notifies nobody rather than guessing.
     */
    /**
     * @return array{user: User, currency: string}|null
     */
    private function walletOwner(string $walletId): ?array
    {
        $wallet = DB::table('wallets')->where('id', $walletId)->first();

        if ($wallet === null) {
            return null;
        }

        // whereKey()->first() rather than find(): find() accepts an array and
        // so is typed as possibly returning a Collection, which PHPStan
        // rightly refuses to read ->user from.
        $user = match ($wallet->owner_type) {
            'passenger' => Passenger::query()
                ->withoutGlobalScopes()
                ->with('user')
                ->whereKey($wallet->owner_id)
                ->first()?->user,

            'employee' => Employee::query()
                ->withoutGlobalScopes()
                ->with('user')
                ->whereKey($wallet->owner_id)
                ->first()?->user,

            default => null,
        };

        if ($user === null) {
            return null;
        }

        // Payments inherit their wallet's currency; a Payment deliberately
        // has no duplicate currency column. Never format a non-EGP wallet as
        // EGP merely because that is the tenant default.
        return [
            'user' => $user,
            'currency' => (string) $wallet->currency,
        ];
    }

    /**
     * A refund has started but not yet landed.
     *
     * Finance staff only. The passenger is deliberately not told here: they
     * are told when the money actually arrives, or when it fails. Announcing
     * "your refund is being processed" adds a message that changes nothing
     * they can act on, and invites them to expect the money sooner than it
     * will come.
     *
     * @param  array{user: User, currency: string}  $owner
     */
    private function refundRequested(Payment $payment, array $owner, PaymentStatusChanged $event): void
    {
        $staff = app(StaffRecipients::class)
            ->forTenant($event->tenantId, StaffRecipients::FINANCE);

        if ($staff->isEmpty()) {
            return;
        }

        $amount = $payment->refunded_amount > 0 ? $payment->refunded_amount : $payment->amount;

        Notification::send($staff, new OperationsAlertNotification(
            event: OperationsAlertNotification::REFUND_REQUESTED,
            subject: $payment->id,
            label: (string) ($payment->refund_reference ?? $payment->gateway_reference ?? $payment->id),
            amount: $amount,
            currency: $owner['currency'],
            tenant: $event->tenantId,
        ));
    }
}
