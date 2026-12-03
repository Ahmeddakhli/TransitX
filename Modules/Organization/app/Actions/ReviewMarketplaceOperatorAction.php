<?php

declare(strict_types=1);

namespace Modules\Organization\Actions;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Organization\Enums\MarketplaceApprovalStatus;
use Modules\Organization\Models\Tenant;

class ReviewMarketplaceOperatorAction
{
    /**
     * @return list<MarketplaceApprovalStatus>
     */
    public static function allowedTransitions(MarketplaceApprovalStatus $currentStatus): array
    {
        return match ($currentStatus) {
            MarketplaceApprovalStatus::Draft => [
                MarketplaceApprovalStatus::PendingReview,
            ],
            MarketplaceApprovalStatus::PendingReview => [
                MarketplaceApprovalStatus::Approved,
                MarketplaceApprovalStatus::Rejected,
            ],
            MarketplaceApprovalStatus::Rejected => [
                MarketplaceApprovalStatus::PendingReview,
            ],
            MarketplaceApprovalStatus::Approved => [
                MarketplaceApprovalStatus::Suspended,
            ],
            MarketplaceApprovalStatus::Suspended => [
                MarketplaceApprovalStatus::Approved,
                MarketplaceApprovalStatus::Rejected,
            ],
        };
    }

    /**
     * Apply an explicit platform-admin review decision.
     *
     * The Tenant model records every persisted state transition in its
     * append-only marketplace review log.
     */
    public function execute(
        string $tenantId,
        User $actor,
        MarketplaceApprovalStatus $nextStatus,
        ?string $reason = null,
    ): Tenant {
        if (! $actor->is_platform_admin) {
            throw new AuthorizationException('Only platform administrators may review marketplace operators.');
        }

        $reason = trim((string) $reason);
        $reason = $reason === '' ? null : $reason;

        if (in_array($nextStatus, [
            MarketplaceApprovalStatus::Rejected,
            MarketplaceApprovalStatus::Suspended,
        ], true) && $reason === null) {
            throw new InvalidArgumentException('A reason is required to reject or suspend an operator.');
        }

        return DB::transaction(function () use ($tenantId, $nextStatus, $reason): Tenant {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenantId);
            $currentStatus = $tenant->marketplace_status;

            if ($currentStatus === $nextStatus) {
                throw new InvalidArgumentException('The operator already has this marketplace status.');
            }

            $allowed = self::allowedTransitions($currentStatus);

            if (! in_array($nextStatus, $allowed, true)) {
                throw new InvalidArgumentException(sprintf(
                    'Marketplace status cannot transition from %s to %s.',
                    $currentStatus->value,
                    $nextStatus->value,
                ));
            }

            $tenant->marketplace_status = $nextStatus;
            $tenant->marketplace_review_reason = $reason;
            $tenant->save();

            return $tenant->fresh() ?? $tenant;
        });
    }
}
