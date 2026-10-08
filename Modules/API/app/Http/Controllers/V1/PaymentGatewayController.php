<?php

declare(strict_types=1);

namespace Modules\API\Http\Controllers\V1;

use App\Http\Concerns\ApiResponds;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Modules\Booking\Models\Passenger;
use Modules\Finance\Actions\SettleBookingPaymentAction;
use Modules\Finance\Enums\PaymentStatus;
use Modules\Finance\Models\Payment;
use Modules\Finance\Models\Wallet;
use Modules\Finance\Services\PaymentGateway\FawryGateway;
use Modules\Finance\Services\PaymentGateway\PaymentGatewayManager;
use Modules\Finance\Services\PaymentGateway\PaymobGateway;
use Modules\Finance\Services\PaymentGateway\StripeGateway;
use Modules\Finance\Services\WalletService;
use RuntimeException;

class PaymentGatewayController extends Controller
{
    use ApiResponds;

    public function __construct(
        private readonly PaymentGatewayManager $gatewayManager,
        private readonly WalletService $walletService,
        private readonly SettleBookingPaymentAction $settleBooking,
    ) {
    }

    /**
     * Get available payment methods.
     *
     * GET /api/v1/payments/methods
     */
    public function methods(): JsonResponse
    {
        $methods = $this->gatewayManager->availableMethods();

        return $this->respondSuccess([
            'methods' => $methods,
        ]);
    }

    /**
     * Top up the wallet via a selected payment gateway.
     *
     * POST /api/v1/wallet/topup
     */
    public function topUp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            // Derived from what is actually registered, so a driver that is not
            // available in this environment (e.g. the fake one in production)
            // is not an accepted value either.
            'gateway' => ['required', 'string', Rule::in(array_keys($this->gatewayManager->all()))],
            'amount' => 'required|integer|min:100', // Minimum 1 unit in minor currency
            'currency' => 'nullable|string|size:3',
            'redirect_url' => 'nullable|string|url',
        ]);

        $passenger = $this->resolvePassenger($request);

        if ($passenger === null) {
            return $this->respondError('Authenticated user is not a passenger.', 403);
        }

        // Resolve the passenger's wallet via the polymorphic owner relationship.
        /** @var Wallet|null $wallet */
        $wallet = Wallet::query()
            ->where('owner_type', 'passenger')
            ->where('owner_id', $passenger->id)
            ->first();

        if ($wallet === null) {
            return $this->respondError('Passenger does not have a wallet.', 404);
        }

        $gateway = $this->gatewayManager->driver($validated['gateway']);

        $result = $gateway->topUp(
            walletId: $wallet->id,
            amount: (int) $validated['amount'],
            currency: $validated['currency'] ?? $wallet->currency,
            options: array_filter([
                'redirect_url' => $validated['redirect_url'] ?? null,
            ]),
        );

        // If the payment was successful (e.g. fake gateway), credit the wallet immediately.
        if ($result['payment']->status->value === 'success') {
            $this->walletService->credit(
                walletId: $wallet->id,
                amount: (int) $validated['amount'],
                description: 'Wallet top-up via ' . $validated['gateway'],
                referenceType: 'payment',
                referenceId: $result['payment']->id,
            );
        }

        return $this->respondSuccess([
            'payment' => [
                'id' => $result['payment']->id,
                'amount' => $result['payment']->amount,
                'gateway' => $result['payment']->gateway,
                'status' => $result['payment']->status->value,
                'gateway_reference' => $result['payment']->gateway_reference,
            ],
            'redirect_url' => $result['redirect_url'] ?? null,
            'transaction_id' => $result['transaction_id'] ?? null,
        ], 'Top-up initiated');
    }

    /**
     * Handle Paymob webhook callback.
     *
     * POST /api/v1/payments/webhooks/paymob
     *
     * Paymob sends transaction updates with HMAC signature for verification.
     */
    public function webhookPaymob(Request $request): JsonResponse
    {
        $signature = $request->header('hmac');

        if ($signature === null) {
            return $this->respondError('Missing HMAC signature.', 400);
        }

        /** @var PaymobGateway $gateway */
        $gateway = $this->gatewayManager->driver('paymob');

        /** @var array<string, mixed> $data */
        $data = $request->all();

        if (! $gateway->verifyWebhookSignature($data, $signature)) {
            return $this->respondError('Invalid HMAC signature.', 401);
        }

        $transaction = $data['obj'] ?? $data;

        try {
            $payment = $gateway->processWebhook($transaction);

            // Credit on the TRANSITION into success, not on the sight of a
            // success payload. `processWebhook` already refuses to re-apply a
            // status the payment already holds, but it still returns a payment
            // whose status reads `success`, so crediting on the value alone
            // paid out again on every redelivery — and a webhook is trivially
            // replayable, since the signature covers the body and an unchanged
            // body stays correctly signed. `wasChanged()` is true only when
            // this delivery is what moved the payment.
            if ($payment->status === PaymentStatus::Success && $payment->wasChanged('status')) {
                $this->walletService->credit(
                    walletId: $payment->wallet_id,
                    amount: $payment->amount,
                    description: 'Wallet top-up via Paymob',
                    referenceType: 'payment',
                    referenceId: $payment->id,
                );

                // A card payment taken FOR A BOOKING spends the credit again
                // immediately and confirms the seat. A plain top-up has no
                // booking attached and this is a no-op. Inside the same
                // transition guard, so a redelivered webhook cannot confirm
                // twice.
                $this->settleBooking->execute($payment);
            }

            return $this->respondSuccess([
                'payment_id' => $payment->id,
                'status' => $payment->status->value,
            ]);
        } catch (RuntimeException $e) {
            return $this->respondError($e->getMessage(), 422);
        }
    }

    /**
     * Handle Fawry status callback.
     *
     * POST /api/v1/payments/webhooks/fawry
     *
     * Fawry calls this endpoint to notify about payment status changes.
     */
    public function webhookFawry(Request $request): JsonResponse
    {
        /** @var FawryGateway $gateway */
        $gateway = $this->gatewayManager->driver('fawry');

        /** @var array<string, mixed> $data */
        $data = $request->all();

        $signature = $data['signature'] ?? $request->header('X-Fawry-Signature', '');

        if (! $gateway->verifyCallbackSignature($data, $signature)) {
            return $this->respondError('Invalid signature.', 401);
        }

        $referenceNumber = $data['referenceNumber'] ?? null;

        if ($referenceNumber === null) {
            return $this->respondError('Missing reference number.', 400);
        }

        $statusCode = (int) ($data['statusCode'] ?? 0);
        $newStatus = $statusCode === 200 ? PaymentStatus::Success : PaymentStatus::Failed;

        $payment = $this->applyWebhookStatus(
            gateway: 'fawry',
            gatewayReference: (string) $referenceNumber,
            newStatus: $newStatus,
            response: $data,
            description: 'Wallet top-up via Fawry',
        );

        if ($payment === null) {
            return $this->respondError('Payment not found.', 404);
        }

        return $this->respondSuccess([
            'payment_id' => $payment->id,
            'status' => $payment->status->value,
        ]);
    }

    /**
     * Handle Stripe webhook callback.
     *
     * POST /api/v1/payments/webhooks/stripe
     *
     * Stripe sends lifecycle events for PaymentIntents with signature verification.
     */
    public function webhookStripe(Request $request): JsonResponse
    {
        $signature = $request->header('Stripe-Signature');

        if ($signature === null) {
            return $this->respondError('Missing Stripe signature.', 400);
        }

        /** @var StripeGateway $gateway */
        $gateway = $this->gatewayManager->driver('stripe');

        $rawPayload = $request->getContent();

        if (! $gateway->verifyWebhookSignature($rawPayload, $signature)) {
            return $this->respondError('Invalid Stripe signature.', 401);
        }

        /** @var array<string, mixed> $event */
        $event = $request->all();

        $eventType = $event['type'] ?? '';
        $intent = $event['data']['object'] ?? [];

        // Only process payment_intent events.
        if (! str_starts_with($eventType, 'payment_intent.')) {
            return $this->respondSuccess(['received' => true]);
        }

        $intentId = $intent['id'] ?? null;

        if ($intentId === null) {
            return $this->respondError('Missing PaymentIntent ID.', 400);
        }

        $intentStatus = $intent['status'] ?? '';

        $newStatus = match ($intentStatus) {
            'succeeded' => PaymentStatus::Success,
            'processing' => PaymentStatus::Pending,
            'requires_payment_method' => PaymentStatus::Pending,
            default => PaymentStatus::Failed,
        };

        $payment = $this->applyWebhookStatus(
            gateway: 'stripe',
            gatewayReference: (string) $intentId,
            newStatus: $newStatus,
            response: $intent,
            description: 'Wallet top-up via Stripe',
        );

        if ($payment === null) {
            return $this->respondError('Payment not found.', 404);
        }

        return $this->respondSuccess([
            'payment_id' => $payment->id,
            'status' => $payment->status->value,
        ]);
    }

    /**
     * Apply an inbound webhook status to a payment, and credit the wallet if —
     * and only if — this delivery is what moved the payment into success.
     *
     * Paymob had a state machine guard inside its gateway class; Fawry and
     * Stripe wrote the status straight onto the row. That left them with two
     * problems the Paymob path did not have:
     *
     *   - A replayed success credited the wallet again, every time. The
     *     signature is computed over the body, so an unchanged body replays
     *     indefinitely as a valid request.
     *   - A redelivered success arriving after a refund moved the payment back
     *     to Success, claiming money we had already returned.
     *
     * The row is locked for the duration, so two deliveries racing each other
     * — which is how providers actually behave on retry — serialise instead of
     * both observing Pending and both paying out.
     *
     * @param  array<string, mixed>  $response
     */
    private function applyWebhookStatus(
        string $gateway,
        string $gatewayReference,
        PaymentStatus $newStatus,
        array $response,
        string $description,
    ): ?Payment {
        return DB::transaction(function () use (
            $gateway,
            $gatewayReference,
            $newStatus,
            $response,
            $description,
        ): ?Payment {
            /** @var Payment|null $payment */
            $payment = Payment::query()
                ->where('gateway', $gateway)
                ->where('gateway_reference', $gatewayReference)
                ->lockForUpdate()
                ->first();

            if ($payment === null) {
                return null;
            }

            $previous = $payment->status;

            if ($previous === $newStatus) {
                // Duplicate delivery. Keep the latest payload for the record
                // and change nothing else.
                $payment->update(['gateway_response' => $response]);

                return $payment;
            }

            if (! $previous->canTransitionTo($newStatus)) {
                Log::warning('Ignoring webhook that would reverse a settled payment', [
                    'gateway' => $gateway,
                    'payment_id' => $payment->getKey(),
                    'current' => $previous->value,
                    'attempted' => $newStatus->value,
                ]);

                return $payment;
            }

            $payment->update([
                'status' => $newStatus,
                'gateway_response' => $response,
                'captured_at' => $newStatus === PaymentStatus::Success
                    ? now()
                    : $payment->captured_at,
            ]);

            if ($newStatus === PaymentStatus::Success) {
                $this->walletService->credit(
                    walletId: $payment->wallet_id,
                    amount: $payment->amount,
                    description: $description,
                    referenceType: 'payment',
                    referenceId: $payment->id,
                );

                // See the Paymob handler: settles the booking this card
                // payment was taken for, and does nothing for a plain top-up.
                // Reached only on a genuine transition into success, which is
                // what makes it replay-safe.
                $this->settleBooking->execute($payment);
            }

            return $payment;
        });
    }

    /**
     * Resolve the passenger from the authenticated user.
     */
    private function resolvePassenger(Request $request): ?Passenger
    {
        /** @var \App\Models\User|null $user */
        $user = $request->user();

        if ($user === null) {
            return null;
        }

        return Passenger::query()->where('user_id', $user->id)->first();
    }
}
