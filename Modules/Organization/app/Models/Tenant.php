<?php

declare(strict_types=1);

namespace Modules\Organization\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Organization\Enums\MarketplaceApprovalStatus;
use Modules\Organization\Enums\TenantStatus;

/**
 * @property string $id
 * @property string $name
 * @property string $slug
 * @property string $plan
 * @property string $platform_fee_type
 * @property int $platform_fee_value
 * @property TenantStatus $status
 * @property MarketplaceApprovalStatus $marketplace_status
 * @property string|null $marketplace_review_reason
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
        'marketplace_status',
        'marketplace_review_reason',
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

    protected static function booted(): void
    {
        static::updated(function (Tenant $tenant): void {
            if (! $tenant->wasChanged(['marketplace_status', 'marketplace_review_reason'])) {
                return;
            }

            $newStatus = $tenant->marketplace_status->value;

            MarketplaceReviewLog::query()->create([
                'tenant_id' => $tenant->id,
                'previous_status' => $tenant->getRawOriginal('marketplace_status'),
                'new_status' => $newStatus,
                'reason' => $tenant->marketplace_review_reason,
                'reviewed_by' => auth()->id(),
                'created_at' => now(),
            ]);
        });
    }

    /** @return HasMany<MarketplaceReviewLog, $this> */
    public function marketplaceReviewLogs(): HasMany
    {
        return $this->hasMany(MarketplaceReviewLog::class)->orderByDesc('created_at');
    }

    public function isOperational(): bool
    {
        if ($this->status === TenantStatus::Trial) {
            return $this->trial_ends_at === null || $this->trial_ends_at->isToday() || $this->trial_ends_at->isFuture();
        }

        return $this->status->isOperational();
    }

    public function isMarketplacePublishable(): bool
    {
        return $this->marketplace_status === MarketplaceApprovalStatus::Approved
            && $this->isOperational();
    }

    /**
     * Limit tenant queries to explicitly approved, operational operators.
     *
     * @param Builder<Tenant> $query
     * @return Builder<Tenant>
     */
    public function scopeMarketplacePublishable(Builder $query): Builder
    {
        return $query
            ->where('marketplace_status', MarketplaceApprovalStatus::Approved->value)
            ->where(function (Builder $operational): void {
                $operational->where('status', TenantStatus::Active->value)
                    ->orWhere(function (Builder $trial): void {
                        $trial->where('status', TenantStatus::Trial->value)
                            ->where(function (Builder $expiry): void {
                                $expiry->whereNull('trial_ends_at')
                                    ->orWhereDate('trial_ends_at', '>=', now()->toDateString());
                            });
                    });
            });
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
