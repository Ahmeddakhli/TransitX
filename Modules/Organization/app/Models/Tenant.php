<?php

declare(strict_types=1);

namespace Modules\Organization\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Modules\Organization\Enums\MarketplaceApprovalStatus;
use Modules\Organization\Enums\TenantStatus;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property string $id
 * @property string $name
 * @property string $slug
 * @property string $plan
 * @property string $platform_fee_type
 * @property int $platform_fee_value
 * @property TenantStatus $status
 * @property MarketplaceApprovalStatus $marketplace_status
 * @property Carbon|null $trial_ends_at
 * @method static Builder<Tenant> marketplacePublishable()
 */
class Tenant extends BaseModel
{
    use LogsActivity;

    public const FEE_PERCENT = 'percent';

    public const FEE_FIXED = 'fixed';

    protected $fillable = [
        'name',
        'slug',
        'plan',
        'platform_fee_type',
        'platform_fee_value',
        'status',
        'marketplace_status',
        'trial_ends_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => TenantStatus::class,
            'marketplace_status' => MarketplaceApprovalStatus::class,
            'trial_ends_at' => 'date',
            'platform_fee_value' => 'integer',
        ];
    }

    public function isOperational(): bool
    {
        if ($this->status === TenantStatus::Trial) {
            return $this->trial_ends_at === null
                || $this->trial_ends_at->isToday()
                || $this->trial_ends_at->isFuture();
        }

        return $this->status->isOperational();
    }

    /**
     * Public marketplace supply requires explicit platform approval and an
     * operational tenant. Billing/trial status alone never grants approval.
     */
    public function isMarketplacePublishable(): bool
    {
        return $this->marketplace_status === MarketplaceApprovalStatus::Approved
            && $this->isOperational();
    }

    /**
     * @param Builder<Tenant> $query
     * @return Builder<Tenant>
     */
    /** @return Builder<Tenant> */
    public static function marketplacePublishableQuery(): Builder
    {
        return static::query()
            ->where('marketplace_status', MarketplaceApprovalStatus::Approved->value)
            ->where(function (Builder $operational): void {
                $operational->where('status', TenantStatus::Active->value)
                    ->orWhere(function (Builder $trial): void {
                        $trial->where('status', TenantStatus::Trial->value)
                            ->where(function (Builder $validTrial): void {
                                $validTrial->whereNull('trial_ends_at')
                                    ->orWhereDate('trial_ends_at', '>=', today()->toDateString());
                            });
                    });
            });
    }

    /**
     * @param Builder<Tenant> $query
     * @return Builder<Tenant>
     */
    public function scopeMarketplacePublishable(Builder $query): Builder
    {
        return $query->whereIn('id', self::marketplacePublishableQuery()->select('id'));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('tenant-marketplace-approval')
            ->logOnly(['marketplace_status'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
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
