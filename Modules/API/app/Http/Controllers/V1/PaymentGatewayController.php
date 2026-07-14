<?php

declare(strict_types=1);

namespace Modules\API\Http\Controllers\V1;

use App\Http\Concerns\ApiResponds;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Booking\Models\Passenger;
use Modules\Finance\Models\Wallet;
use Modules\Finance\Services\PaymentGateway\PaymentGatewayManager;
use Modules\Finance\Services\PaymentGateway\PaymobGateway;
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
            'gateway' => 'required|string|in:fake,paymob,fawry,stripe',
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
