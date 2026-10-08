<?php

declare(strict_types=1);

namespace Modules\Finance\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Models\Booking;
use Modules\Finance\Exceptions\CardPaymentRefused;
use Modules\Finance\Models\Payment;
use Modules\Finance\Models\Wallet;
use Modules\Finance\Services\PaymentGateway\PaymentGatewayManager;
use Modules\Organization\Models\Scopes\TenantOwnedScope;

/**
 * Start a card payment for a booking.
 *
 * Returns the provider's checkout details so the caller can redirect. The
 * booking stays **Pending** until the provider's webhook confirms the money
 * arrived — see {@see SettleBookingPaymentAction}. Nothing here trusts the
 * browser to report success: a passenger returning to the site is a hint that
 * payment may have happened, not evidence of it.
 *
 * ## Everything is derived, nothing is supplied
 *
 * The caller names a booking. Amount, currency, tenant and wallet all come
 * from the database:
 *
 *  - **amount** is `booking.total_amount`. A client-supplied amount is the
 *    oldest bug in online payments — pay 1 piastre, receive a seat.
 *  - **currency** is the booking's.
 *  - **tenant** is the booking's, never a request field.
 *  - **wallet** is the authenticated passenger's own.
 *
 * The only thing the caller chooses is which of their own bookings to pay for,
 * and ownership of that booking is checked here rather than assumed.
 */
class PayBookingByCardAction
{
    /**
     * Gateways that can take a card. `fake` is deliberately absent even though
     * it registers outside production: minting a confirmed booking from a
     * development driver is the same hole as minting wallet balance from one.
     *
     * @var list<string>
     */
    public const CARD_GATEWAYS = ['paymob', 'stripe'];

    public function __construct(
        private readonly PaymentGatewayManager $gateways,
    ) {
    }

    /**
     * @param  string  $userId    The authenticated user, from the session — never from input.
     * @param  array<string, mixed>  $options  Gateway options, e.g. redirect_url.
     * @return array{payment: Payment, redirect_url?: string, transaction_id?: string}
     */
    public function execute(string $bookingId, string $userId, string $gateway, array $options = []): array
    {
        if (! in_array($gateway, self::CARD_GATEWAYS, true)) {
            throw CardPaymentRefused::unprocessable("Gateway '{$gateway}' cannot take card payments.");
        }

        /** @var Booking|null $booking */
        // Tenant scope only — see SettleBookingPaymentAction. A soft-deleted
        // booking must stay unpayable.
        $booking = Booking::query()
            ->withoutGlobalScope(TenantOwnedScope::class)
            ->with('passenger')
            ->whereKey($bookingId)
            ->first();

        // 404-shaped for both "no such booking" and "not yours", so the
        // endpoint cannot be used to discover which booking ids exist.
        if ($booking === null || $booking->passenger?->user_id !== $userId) {
            throw CardPaymentRefused::notFound();
        }

        if ($booking->status !== BookingStatus::Pending) {
            // Paying twice for the same seat is the failure this prevents. A
            // confirmed booking is already paid; a cancelled one no longer
            // holds a seat to pay for.
            throw CardPaymentRefused::unprocessable(
                'This booking cannot be paid for because it is ' . $booking->status->value . '.',
            );
        }

        // Wallets are polymorphic (`owner_type` + `owner_id`), matching how
        // CreateBookingAction resolves the same wallet for a wallet payment.
        /** @var Wallet|null $wallet */
        $wallet = Wallet::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $booking->tenant_id)
            ->where('owner_type', 'passenger')
            ->where('owner_id', $booking->passenger_id)
            ->first();

        if ($wallet === null) {
            throw CardPaymentRefused::unprocessable('Passenger does not have a wallet.');
        }

        $result = $this->gateways->driver($gateway)->topUp(
            walletId: (string) $wallet->getKey(),
            // From the booking, never from the request.
            amount: (int) $booking->total_amount,
            currency: (string) $booking->currency,
            options: $options,
        );

        // The gateways create their own Payment row and know nothing about
        // bookings — deliberately, so adding card checkout did not mean
        // changing four provider implementations. The link is attached here,
        // after creation and long before any webhook can arrive: the provider
        // has to round-trip the passenger through a hosted page first.
        DB::table('payments')
            ->where('id', $result['payment']->getKey())
            ->update(['booking_id' => $booking->getKey()]);

        $result['payment']->refresh();

        return $result;
    }
}
