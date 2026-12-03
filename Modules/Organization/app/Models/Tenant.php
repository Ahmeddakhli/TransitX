<?php

declare(strict_types=1);

namespace Modules\Organization\Models;

use App\Models\BaseModel;
use Illuminate\Support\Carbon;
use Modules\Organization\Enums\TenantStatus;

/**
 * @property string $id
 * @property string $name
 * @property string $slug
 * @property string $plan
 * @property string $platform_fee_type
 * @property int $platform_fee_value
 * @property TenantStatus $status\n * @property MarketplaceApprovalStatus $marketplace_status
 * @property Carbon|null $trial_ends_at
 */
class Tenant extends BaseModel
{
    public const FEE_PERCENT = 'percent';

    public const FEE_FIXED = 'fixed';

    protected $fillable = [
        'name',
        'slug',
        'plan',
        'platform_fee_type',
        'platform_fee_value',
        'status',
        'trial_ends_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => TenantStatus::class,\n            'marketplace_status' => MarketplaceApprovalStatus::class,
            'trial_ends_at' => 'date',
            'platform_fee_value' => 'integer',
        ];
    }

    public function isOperational(): bool
    {
        if ($this->status === TenantStatus::Trial) {
            return $this->trial_ends_at === null || $this->trial_ends_at->isToday() || $this->trial_ends_at->isFuture();
        }

        return $this->status->isOperational();
    }

    /**
     * The platform's fee, in piastres, for one passenger paying $ticketTotal.
     *
     * `fixed` is piastres per passenger; `percent` is basis points of the
     * ticket total, rounded half up. Never more than the ticket itself.
     */
    public function platformFeeFor(int $ticketTotal): int
    {
        $value = (int) $this->platform_fee_value;

        $fee = $this->platform_fee_type === self::FEE_FIXED
            ? $value
            : intdiv($ticketTotal * $value + 5000, 10000);

        return max(0, min($fee, $ticketTotal));
    }
}
