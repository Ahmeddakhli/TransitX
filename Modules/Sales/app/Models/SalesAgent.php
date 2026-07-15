<?php

declare(strict_types=1);

namespace Modules\Sales\Models;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Concerns\BelongsToTenant;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string|null $branch_id
 * @property string $user_id
 * @property string $name
 * @property string $phone
 * @property int $commission_percent Basis points (500 = 5%).
 * @property int $max_discount_percent
 * @property string|null $national_id
 * @property string $status
 */
class SalesAgent extends BaseModel
{
    use BelongsToTenant;
    use SoftDeletes;

    public const string STATUS_ACTIVE = 'active';

    public const string STATUS_INACTIVE = 'inactive';

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'user_id',
        'name',
        'phone',
        'commission_percent',
        'max_discount_percent',
        'national_id',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'commission_percent' => 'integer',
            'max_discount_percent' => 'integer',
            'national_id' => 'encrypted',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return HasMany<CommissionEntry, $this>
     */
    public function commissionEntries(): HasMany
    {
        return $this->hasMany(CommissionEntry::class);
    }

    /**
     * Derived unsettled balance in piastres: SUM(earned) − SUM(clawback)
     * over entries with no settlement (FR-047). Never stored.
     */
    public function unsettledBalance(): int
    {
        return (int) $this->commissionEntries()
            ->whereNull('settlement_id')
            ->selectRaw(
                "COALESCE(SUM(CASE WHEN type = ? THEN amount ELSE -amount END), 0) AS balance",
                [CommissionEntry::TYPE_EARNED],
            )
            ->value('balance');
    }
}
