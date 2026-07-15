<?php

declare(strict_types=1);

namespace Modules\Sales\Events;

use Illuminate\Foundation\Events\Dispatchable;

class CommissionEarned
{
    use Dispatchable;

    public function __construct(
        public string $commissionEntryId,
        public string $tenantId,
        public string $salesAgentId,
        public string $bookingId,
        public int $amount,
    ) {
    }
}
