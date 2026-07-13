<?php

declare(strict_types=1);

namespace Modules\Operations\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Fleet\Models\Driver;
use Modules\Fleet\Models\Vehicle;
use Modules\Organization\Models\Concerns\BelongsToTenant;
use Modules\Organization\Models\Concerns\HasBranchScope;

/**
 * Recurring trip definition that generates actual Trip records
 * for matching dates within a validity window (FR-019).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $branch_id
 * @property string $route_id
 * @property string $vehicle_id
 * @property string $driver_id
 * @property array<int> $days_of_week
 * @property string $departure_time
 * @property string $valid_from
 * @property string $valid_until
 * @property bool $is_active
 */
class TripTemplate extends BaseModel
{
    use BelongsToTenant;
    use HasBranchScope;
    use SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'route_id',
        'vehicle_id',
        'driver_id',
        'days_of_week',
        'departure_time',
        'valid_from',
        'valid_until',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'days_of_week' => 'array',
            'valid_from' => 'date',
            'valid_until' => 'date',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Route, $this>
     */
    public function route(): BelongsTo
    {
        return $this->belongsTo(Route::class);
    }

    /**
     * @return BelongsTo<Vehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /**
     * @return BelongsTo<Driver, $this>
     */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }
}
