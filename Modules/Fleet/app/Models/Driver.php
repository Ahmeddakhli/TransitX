<?php

declare(strict_types=1);

namespace Modules\Fleet\Models;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Concerns\BelongsToTenant;
use Modules\Organization\Models\Concerns\HasBranchScope;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A driver employed by a tenant, optionally linked to a user account for app login.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $branch_id
 * @property string|null $user_id
 * @property string $name
 * @property string $phone
 * @property string $license_number
 * @property \Carbon\Carbon $license_expiry
 * @property string|null $national_id
 * @property string $status
 */
class Driver extends BaseModel
{
    use BelongsToTenant;
    use HasBranchScope;
    use LogsActivity;
    use SoftDeletes;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('driver')
            ->logAll()
            // national_id is encrypted PII — never write it to the audit log.
            ->logExcept(['national_id', 'created_at', 'updated_at'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';

    /** @var list<string> */
    public const STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_INACTIVE,
    ];

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'user_id',
        'name',
        'phone',
        'license_number',
        'license_expiry',
        'national_id',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'license_expiry' => 'date',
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
     * Check if the driver's license is currently valid.
     */
    public function isLicenseValid(): bool
    {
        return $this->license_expiry->isFuture();
    }
}
