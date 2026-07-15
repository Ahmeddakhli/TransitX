<?php

declare(strict_types=1);

namespace Modules\AI\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Modules\Booking\Models\Passenger;
use Modules\Finance\Models\Wallet;
use Stringable;

/**
 * Tool: get the authenticated passenger's wallet balance.
 *
 * Relies on the authenticated user being passed via the request context.
 */
class GetWalletBalanceTool implements Tool
{
    /**
     * The authenticated user ID to resolve the wallet for.
     */
    protected ?string $userId = null;

    /**
     * Set the authenticated user for this tool invocation.
     */
    public function withUser(string $userId): static
    {
        $this->userId = $userId;

        return $this;
    }

    public function description(): Stringable|string
    {
        return 'Get the current wallet balance for the authenticated passenger. Returns the balance in piastres and the reserved amount. Use this when the passenger asks about their balance or wants to confirm they can afford a booking.';
    }

    public function handle(Request $request): Stringable|string
    {
        $userId = $this->userId ?? ($request['user_id'] ?? null);

        if ($userId === null) {
            return json_encode(['error' => 'User not authenticated.']) ?: throw new \RuntimeException('JSON encoding failed');
        }

        $passenger = Passenger::query()->where('user_id', $userId)->first();

        if ($passenger === null) {
            return json_encode([
                'balance' => 0,
                'reserved_balance' => 0,
                'currency' => 'EGP',
                'message' => 'No passenger wallet found. You may need to register as a passenger first.',
            ]) ?: throw new \RuntimeException('JSON encoding failed');
        }

        $wallet = Wallet::query()
            ->where('owner_type', 'passenger')
            ->where('owner_id', $passenger->id)
            ->first();

        if ($wallet === null) {
            return json_encode([
                'balance' => 0,
                'reserved_balance' => 0,
                'currency' => 'EGP',
                'message' => 'No wallet found. Please top up to activate your wallet.',
            ]) ?: throw new \RuntimeException('JSON encoding failed');
        }

        return json_encode([
            'balance' => (int) $wallet->balance,
            'reserved_balance' => (int) $wallet->reserved_balance,
            'available_balance' => (int) ($wallet->balance - $wallet->reserved_balance),
            'currency' => $wallet->currency,
        ]) ?: throw new \RuntimeException('JSON encoding failed');
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'user_id' => $schema->string()
                ->description('The authenticated user UUID (injected automatically).')
                ->required(),
        ];
    }
}
