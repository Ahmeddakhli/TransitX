<?php

declare(strict_types=1);

namespace Modules\Finance\Enums;

/**
 * Immutable wallet transaction types.
 */
enum WalletTransactionType: string
{
    case Credit = 'credit';
    case Debit = 'debit';
    case Reserve = 'reserve';
    case Release = 'release';
    case Refund = 'refund';

    /**
     * @return array<string, list<self>>
     */
    public static function transitions(): array
    {
        return [
            self::Credit->value => [],
            self::Debit->value => [],
            self::Reserve->value => [self::Release, self::Debit],
            self::Release->value => [],
            self::Refund->value => [],
        ];
    }
}
