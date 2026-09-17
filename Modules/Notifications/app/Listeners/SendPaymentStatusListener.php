<?php

declare(strict_types=1);

namespace Modules\Notifications\Listeners;

use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\Booking\Models\Passenger;
use Modules\Finance\Events\PaymentStatusChanged;
use Modules\Finance\Models\Payment;
use Modules\Notifications\Notifications\WalletTopUpNotification;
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
        if (! $event->isCapture() && ! $event->isFailure() && ! $event->isAwaitingCustomer()) {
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

        Notification::send($owner['user'], new WalletTopUpNotification(
            paymentId: $payment->id,
            status: $event->to,
            amount: $event->amount,
            currency: $owner['currency'],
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
}
