<?php

declare(strict_types=1);

namespace Modules\API\Http\Controllers\V1;

use App\Http\Concerns\ApiResponds;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Booking\Models\Passenger;
use Modules\Finance\Models\Wallet;
use Modules\Finance\Models\WalletTransaction;

class WalletController extends Controller
{
    use ApiResponds;

    /**
     * Get the authenticated passenger's wallet balance.
     *
     * GET /api/v1/wallet
     */
    public function show(Request $request): JsonResponse
    {
        $wallet = $this->resolveWallet($request);

        if ($wallet === null) {
            return $this->respondError('Passenger does not have a wallet.', 404);
        }

        return $this->respondSuccess([
            'wallet' => [
                'id' => $wallet->id,
                'balance' => $wallet->balance,
                'reserved_balance' => $wallet->reserved_balance,
                'currency' => $wallet->currency,
            ],
        ]);
    }

    /**
     * Get paginated wallet transaction history with reference links.
     *
     * GET /api/v1/wallet/transactions
     */
    public function transactions(Request $request): JsonResponse
    {
        $wallet = $this->resolveWallet($request);

        if ($wallet === null) {
            return $this->respondError('Passenger does not have a wallet.', 404);
        }

        $transactions = WalletTransaction::query()
            ->where('wallet_id', $wallet->id)
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        $items = array_map(function (WalletTransaction $tx): array {
            return [
                'id' => $tx->id,
                'type' => $tx->type,
                'amount' => $tx->amount,
                'balance_before' => $tx->balance_before,
                'balance_after' => $tx->balance_after,
                'description' => $tx->description,
                'reference' => $tx->reference_type !== null && $tx->reference_id !== null
                    ? [
                        'type' => $tx->reference_type,
                        'id' => $tx->reference_id,
                    ]
                    : null,
                'created_at' => $tx->created_at,
            ];
        }, $transactions->items());

        return $this->respondSuccess([
            'transactions' => $items,
            'meta' => [
                'current_page' => $transactions->currentPage(),
                'last_page' => $transactions->lastPage(),
                'per_page' => $transactions->perPage(),
                'total' => $transactions->total(),
            ],
        ]);
    }

    /**
     * Resolve the passenger's wallet from the authenticated user.
     */
    private function resolveWallet(Request $request): ?Wallet
    {
        /** @var \App\Models\User|null $user */
        $user = $request->user();

        if ($user === null) {
            return null;
        }

        $passenger = Passenger::query()->where('user_id', $user->id)->first();

        if ($passenger === null) {
            return null;
        }

        /** @var Wallet|null */
        return Wallet::query()
            ->where('owner_type', 'passenger')
            ->where('owner_id', $passenger->id)
            ->first();
    }
}
