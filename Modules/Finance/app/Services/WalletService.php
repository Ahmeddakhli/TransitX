<?php

declare(strict_types=1);

namespace Modules\Finance\Services;

use Illuminate\Support\Facades\DB;
use Modules\Finance\Exceptions\InsufficientBalanceException;
use Modules\Finance\Models\Wallet;
use Modules\Finance\Models\WalletTransaction;

class WalletService
{
    /**
     * Add funds to the wallet (balance += amount).
     */
    public function credit(
        string $walletId,
        int $amount,
        string $description,
        ?string $referenceType = null,
        ?string $referenceId = null,
    ): WalletTransaction {
        return DB::transaction(function () use ($walletId, $amount, $description, $referenceType, $referenceId): WalletTransaction {
            /** @var Wallet $wallet */
            $wallet = Wallet::query()->lockForUpdate()->findOrFail($walletId);

            $balanceBefore = $wallet->balance;
            $wallet->increment('balance', $amount);

            return $this->recordTransaction(
                wallet: $wallet,
                type: 'credit',
                amount: $amount,
                balanceBefore: $balanceBefore,
                balanceAfter: $wallet->balance,
                description: $description,
                referenceType: $referenceType,
                referenceId: $referenceId,
            );
        });
    }

    /**
     * Deduct funds from the wallet (balance -= amount).
     *
     * @throws InsufficientBalanceException
     */
    public function debit(
        string $walletId,
        int $amount,
        string $description,
        ?string $referenceType = null,
        ?string $referenceId = null,
    ): WalletTransaction {
        return DB::transaction(function () use ($walletId, $amount, $description, $referenceType, $referenceId): WalletTransaction {
            /** @var Wallet $wallet */
            $wallet = Wallet::query()->lockForUpdate()->findOrFail($walletId);

            if ($wallet->balance < $amount) {
                throw new InsufficientBalanceException(
                    available: $wallet->balance,
                    required: $amount,
                );
            }

            $balanceBefore = $wallet->balance;
            $wallet->decrement('balance', $amount);

            return $this->recordTransaction(
                wallet: $wallet,
                type: 'debit',
                amount: $amount,
                balanceBefore: $balanceBefore,
                balanceAfter: $wallet->balance,
                description: $description,
                referenceType: $referenceType,
                referenceId: $referenceId,
            );
        });
    }

    /**
     * Reserve funds from balance to reserved_balance for a pending booking.
     *
     * @throws InsufficientBalanceException
     */
    public function reserve(
        string $walletId,
        int $amount,
        string $description,
        ?string $referenceType = null,
        ?string $referenceId = null,
    ): WalletTransaction {
        return DB::transaction(function () use ($walletId, $amount, $description, $referenceType, $referenceId): WalletTransaction {
            /** @var Wallet $wallet */
            $wallet = Wallet::query()->lockForUpdate()->findOrFail($walletId);

            if ($wallet->balance < $amount) {
                throw new InsufficientBalanceException(
                    available: $wallet->balance,
                    required: $amount,
                );
            }

            $balanceBefore = $wallet->balance;
            $wallet->decrement('balance', $amount);
            $wallet->increment('reserved_balance', $amount);

            return $this->recordTransaction(
                wallet: $wallet,
                type: 'reserve',
                amount: $amount,
                balanceBefore: $balanceBefore,
                balanceAfter: $wallet->balance,
                description: $description,
                referenceType: $referenceType,
                referenceId: $referenceId,
            );
        });
    }

    /**
     * Release previously reserved funds back to balance (e.g., booking cancelled before capture).
     */
    public function release(
        string $walletId,
        int $amount,
        string $description,
        ?string $referenceType = null,
        ?string $referenceId = null,
    ): WalletTransaction {
        return DB::transaction(function () use ($walletId, $amount, $description, $referenceType, $referenceId): WalletTransaction {
            /** @var Wallet $wallet */
            $wallet = Wallet::query()->lockForUpdate()->findOrFail($walletId);

            $balanceBefore = $wallet->balance;
            $wallet->increment('balance', $amount);
            $wallet->decrement('reserved_balance', $amount);

            return $this->recordTransaction(
                wallet: $wallet,
                type: 'release',
                amount: $amount,
                balanceBefore: $balanceBefore,
                balanceAfter: $wallet->balance,
                description: $description,
                referenceType: $referenceType,
                referenceId: $referenceId,
            );
        });
    }

    /**
     * Refund — return funds to balance (e.g., booking refund after capture).
     */
    public function refund(
        string $walletId,
        int $amount,
        string $description,
        ?string $referenceType = null,
        ?string $referenceId = null,
    ): WalletTransaction {
        return DB::transaction(function () use ($walletId, $amount, $description, $referenceType, $referenceId): WalletTransaction {
            /** @var Wallet $wallet */
            $wallet = Wallet::query()->lockForUpdate()->findOrFail($walletId);

            $balanceBefore = $wallet->balance;
            $wallet->increment('balance', $amount);

            return $this->recordTransaction(
                wallet: $wallet,
                type: 'refund',
                amount: $amount,
                balanceBefore: $balanceBefore,
                balanceAfter: $wallet->balance,
                description: $description,
                referenceType: $referenceType,
                referenceId: $referenceId,
            );
        });
    }

    /**
     * Record an immutable wallet transaction.
     */
    private function recordTransaction(
        Wallet $wallet,
        string $type,
        int $amount,
        int $balanceBefore,
        int $balanceAfter,
        string $description,
        ?string $referenceType,
        ?string $referenceId,
    ): WalletTransaction {
        /** @var WalletTransaction $transaction */
        $transaction = WalletTransaction::query()->create([
            'tenant_id' => $wallet->tenant_id,
            'wallet_id' => $wallet->id,
            'type' => $type,
            'amount' => $amount,
            'balance_before' => $balanceBefore,
            'balance_after' => $balanceAfter,
            'description' => $description,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'created_at' => now(),
        ]);

        return $transaction;
    }
}
