<?php

declare(strict_types=1);

namespace Modules\Fleet\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Concerns\BelongsToTenant;
use Modules\Organization\Models\Concerns\HasBranchScope;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A physical vehicle owned by a tenant, assigned to a branch.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $branch_id
 * @property string $vehicle_type_id
 * @property string $plate_number
 * @property string|null $make
 * @property string|null $model
 * @property int|null $year
 * @property string $status
 * @property array<int, string> $amenities
 * @property \Carbon\Carbon|null $insurance_expiry
 * @property \Carbon\Carbon|null $inspection_expiry
 * @property \Carbon\Carbon|null $registration_expiry
 * @property string|null $seat_layout_id
 */
class Vehicle extends BaseModel
{
    use BelongsToTenant;
    use HasBranchScope;
    use LogsActivity;
    use SoftDeletes;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('vehicle')
            ->logAll()
            ->logExcept(['created_at', 'updated_at'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    public const STATUS_ACTIVE = 'active';
    public const STATUS_MAINTENANCE = 'maintenance';
    public const STATUS_INACTIVE = 'inactive';

    /** @var list<string> */
    public const STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_MAINTENANCE,
        self::STATUS_INACTIVE,
    ];

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'vehicle_type_id',
        'plate_number',
        'make',
        'model',
        'year',
        'status',
        'amenities',
        'insurance_expiry',
        'inspection_expiry',
        'registration_expiry',
        'seat_layout_id',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'amenities' => 'array',
            'insurance_expiry' => 'date',
            'inspection_expiry' => 'date',
            'registration_expiry' => 'date',
        ];
    }

    /**
     * @return BelongsTo<VehicleType, $this>
     */
    public function vehicleType(): BelongsTo
    {
        return $this->belongsTo(VehicleType::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return HasMany<Seat, $this>
     */
    public function seats(): HasMany
    {
        return $this->hasMany(Seat::class);
    }

    /**
     * The seat map this vehicle is laid out from.
     *
     * The seat_layout_id column and the VehicleForm select both existed, but
     * the relation did not — so rendering the Create Vehicle page threw
     * "relationship [seatLayout] does not exist" and the screen was unusable.
     *
     * @return BelongsTo<SeatLayout, $this>
     */
    public function seatLayout(): BelongsTo
    {
        return $this->belongsTo(SeatLayout::class);
    }

    /**
     * Check if the vehicle is available for trip scheduling.
     * Vehicles under maintenance cannot be scheduled (FR-013).
     */
    public function isAvailableForScheduling(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * Get document expiry dates.
     *
     * @return array{insurance_expiry: string|null, inspection_expiry: string|null, registration_expiry: string|null}
     */
    public function getExpiringDocuments(): array
    {
        return [
            'insurance_expiry' => $this->insurance_expiry?->toDateString(),
            'inspection_expiry' => $this->inspection_expiry?->toDateString(),
            'registration_expiry' => $this->registration_expiry?->toDateString(),
        ];
    }
}
