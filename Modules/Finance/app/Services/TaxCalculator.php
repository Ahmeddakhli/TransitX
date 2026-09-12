<?php

declare(strict_types=1);

namespace Modules\Finance\Services;

use Modules\Finance\Models\TaxDefinition;

/**
 * Resolves the tax a tenant charges on a booking.
 *
 * Percentages are stored in basis points (1400 = 14.00%) so no floating-point
 * arithmetic ever touches money. Tax is exclusive: the result is added on top
 * of the post-discount fare.
 *
 * Extracted so the booking funnel preview, the counter-sale screen and
 * CreateBookingAction all quote the same number. They previously did not —
 * the action computed tax while both previews ignored it.
 */
class TaxCalculator
{
    /**
     * Combined basis points of every active tax for the tenant.
     */
    public function basisPointsFor(string $tenantId): int
    {
        return (int) TaxDefinition::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->sum('percentage');
    }

    /**
     * Tax due on an amount already net of discounts, in piastres.
     */
    public function taxFor(int $amount, string $tenantId): int
    {
        if ($amount <= 0) {
            return 0;
        }

        return (int) round($amount * $this->basisPointsFor($tenantId) / 10000);
    }
}
