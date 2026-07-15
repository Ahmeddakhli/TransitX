<?php

declare(strict_types=1);

namespace Modules\Sales\Actions;

use Modules\Booking\Models\Booking;
use Modules\Sales\Events\CommissionEarned;
use Modules\Sales\Models\CommissionEntry;
use Modules\Sales\Models\SalesAgent;

/**
 * Records the immutable earned-commission ledger entry for an agent sale (FR-047).
 * Commission is computed on the booking's total (fare − discount, excl. tax),
 * rounded to the nearest piastre, at the agent's rate snapshotted at sale time.
 */
class RecordCommissionAction
{
    public function execute(Booking $booking, SalesAgent $agent): CommissionEntry
    {
        $amount = (int) round($booking->total_amount * $agent->commission_percent / 10000);

        $entry = CommissionEntry::query()->create([
            'tenant_id' => $booking->tenant_id,
            'sales_agent_id' => $agent->id,
            'booking_id' => $booking->id,
            'type' => CommissionEntry::TYPE_EARNED,
            'amount' => $amount,
            'rate_percent' => $agent->commission_percent,
        ]);

        CommissionEarned::dispatch(
            commissionEntryId: $entry->id,
            tenantId: $booking->tenant_id,
            salesAgentId: $agent->id,
            bookingId: $booking->id,
            amount: $amount,
        );

        return $entry;
    }
}
