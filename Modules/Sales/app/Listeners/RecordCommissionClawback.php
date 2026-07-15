<?php

declare(strict_types=1);

namespace Modules\Sales\Listeners;

use Modules\Booking\Events\BookingRefunded;
use Modules\Sales\Models\CommissionEntry;

/**
 * Clawback on refund (FR-049): a refunded commissioned booking gets a
 * reversing ledger entry. Earned entries are never mutated — a settled
 * commission claws back as a fresh unsettled entry that nets against the
 * agent's next settlement.
 */
class RecordCommissionClawback
{
    public function handle(BookingRefunded $event): void
    {
        $earned = CommissionEntry::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $event->tenantId)
            ->where('booking_id', $event->bookingId)
            ->where('type', CommissionEntry::TYPE_EARNED)
            ->get();

        foreach ($earned as $entry) {
            $alreadyClawedBack = CommissionEntry::query()
                ->withoutGlobalScopes()
                ->where('tenant_id', $event->tenantId)
                ->where('booking_id', $event->bookingId)
                ->where('sales_agent_id', $entry->sales_agent_id)
                ->where('type', CommissionEntry::TYPE_CLAWBACK)
                ->exists();

            if ($alreadyClawedBack) {
                continue;
            }

            CommissionEntry::query()->create([
                'tenant_id' => $entry->tenant_id,
                'sales_agent_id' => $entry->sales_agent_id,
                'booking_id' => $entry->booking_id,
                'type' => CommissionEntry::TYPE_CLAWBACK,
                'amount' => $entry->amount,
                'rate_percent' => $entry->rate_percent,
            ]);
        }
    }
}
