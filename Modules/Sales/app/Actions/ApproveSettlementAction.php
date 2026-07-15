<?php

declare(strict_types=1);

namespace Modules\Sales\Actions;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Sales\Models\AgentSettlement;
use Modules\Sales\Models\CommissionEntry;
use Modules\Sales\Models\SalesAgent;

/**
 * Accountant-approved agent payout (FR-048). Locks the agent's unsettled
 * ledger entries, derives the payable total (earned − clawback), creates the
 * settlement, and stamps every entry's settlement_id in one DB transaction
 * so concurrent approvals can never settle the same entry twice (SC-014).
 */
class ApproveSettlementAction
{
    public function execute(
        SalesAgent $agent,
        string $approvedBy,
        ?string $notes = null,
    ): AgentSettlement {
        return DB::transaction(function () use ($agent, $approvedBy, $notes): AgentSettlement {
            $entries = CommissionEntry::query()
                ->withoutGlobalScopes()
                ->where('tenant_id', $agent->tenant_id)
                ->where('sales_agent_id', $agent->id)
                ->whereNull('settlement_id')
                ->lockForUpdate()
                ->get();

            if ($entries->isEmpty()) {
                throw new InvalidArgumentException('Agent has no unsettled commission entries.');
            }

            $total = $entries->sum(fn (CommissionEntry $entry): int => $entry->type === CommissionEntry::TYPE_EARNED
                ? $entry->amount
                : -$entry->amount);

            if ($total < 0) {
                throw new InvalidArgumentException(
                    'Agent balance is negative; clawbacks exceed earnings — nothing to pay out.',
                );
            }

            $settlement = AgentSettlement::query()->create([
                'tenant_id' => $agent->tenant_id,
                'sales_agent_id' => $agent->id,
                'total_amount' => $total,
                'approved_by' => $approvedBy,
                'paid_at' => now(),
                'notes' => $notes,
            ]);

            // Stamp entries individually so the CommissionEntry immutability
            // guard (only settlement_id may change) stays on the write path.
            foreach ($entries as $entry) {
                $entry->settlement_id = $settlement->id;
                $entry->save();
            }

            return $settlement;
        });
    }
}
