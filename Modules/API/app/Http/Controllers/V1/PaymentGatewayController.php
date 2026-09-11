<?php

declare(strict_types=1);

namespace Modules\API\Http\Controllers\V1;

use App\Http\Concerns\ApiResponds;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Booking\Models\Passenger;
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

            // If payment succeeded, credit the wallet.
            if ($payment->status->value === 'success') {
                $this->walletService->credit(
                    walletId: $payment->wallet_id,
                    amount: $payment->amount,
                    description: 'Wallet top-up via Paymob',
                    referenceType: 'payment',
                    referenceId: $payment->id,
                );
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

        /** @var Payment|null $payment */
        $payment = Payment::query()
            ->where('gateway', 'fawry')
            ->where('gateway_reference', $referenceNumber)
            ->first();

        if ($payment === null) {
            return $this->respondError('Payment not found.', 404);
        }

        $statusCode = (int) ($data['statusCode'] ?? 0);
        $newStatus = $statusCode === 200 ? PaymentStatus::Success : PaymentStatus::Failed;

        $payment->update([
            'status' => $newStatus,
            'gateway_response' => $data,
        ]);

        if ($newStatus === PaymentStatus::Success) {
            $this->walletService->credit(
                walletId: $payment->wallet_id,
                amount: $payment->amount,
                description: 'Wallet top-up via Fawry',
                referenceType: 'payment',
                referenceId: $payment->id,
            );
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

        /** @var Payment|null $payment */
        $payment = Payment::query()
            ->where('gateway', 'stripe')
            ->where('gateway_reference', $intentId)
            ->first();

        if ($payment === null) {
            return $this->respondError('Payment not found.', 404);
        }

        $intentStatus = $intent['status'] ?? '';

        $newStatus = match ($intentStatus) {
            'succeeded' => PaymentStatus::Success,
            'processing' => PaymentStatus::Pending,
            'requires_payment_method' => PaymentStatus::Pending,
            default => PaymentStatus::Failed,
        };

        $payment->update([
            'status' => $newStatus,
            'gateway_response' => $intent,
        ]);

        if ($newStatus === PaymentStatus::Success) {
            $this->walletService->credit(
                walletId: $payment->wallet_id,
                amount: $payment->amount,
                description: 'Wallet top-up via Stripe',
                referenceType: 'payment',
                referenceId: $payment->id,
            );
        }

        return $this->respondSuccess([
            'payment_id' => $payment->id,
            'status' => $payment->status->value,
        ]);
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
