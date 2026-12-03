<?php

declare(strict_types=1);

namespace Modules\Operations\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Booking\Models\Booking;
use Modules\Fleet\Models\Driver;
use Modules\Fleet\Models\Vehicle;
use Modules\Operations\Enums\TripStatus;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Concerns\BelongsToTenant;
use Modules\Organization\Models\Concerns\HasBranchScope;
use Modules\Organization\Models\Tenant;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $branch_id
 * @property string $route_id
 * @property string $vehicle_id
 * @property string $driver_id
 * @property string $reference_number
 * @property \Carbon\Carbon $departure_date
 * @property \Carbon\Carbon $scheduled_departure
 * @property \Carbon\Carbon $scheduled_arrival
 * @property \Carbon\Carbon|null $actual_departure
 * @property \Carbon\Carbon|null $actual_arrival
 * @property TripStatus $status
 * @property string|null $cancellation_reason
 * @property \Carbon\Carbon|null $cancelled_at
 * @property string|null $trip_template_id
 * @property array<mixed> $metadata
 * @property string|null $deleted_at
 */
class Trip extends BaseModel
{
    use BelongsToTenant;
    use HasBranchScope;
    use LogsActivity;
    use SoftDeletes;

    /**
     * Public marketplace supply only; internal operations queries stay unrestricted.
     *
     * @param Builder<Trip> $query
     * @return Builder<Trip>
     */
    public function scopeMarketplacePublishable(Builder $query): Builder
    {
        return $query
            ->whereIn('tenant_id', Tenant::query()->marketplacePublishable()->select('id'))
            ->whereHas('route', function (Builder $route): void {
                $route->where('is_active', true)
                    ->whereHas('originStation', fn (Builder $station) => $station->where('is_active', true))
                    ->whereHas('destinationStation', fn (Builder $station) => $station->where('is_active', true));
            });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('trip')
            ->logOnly(['status', 'actual_departure', 'actual_arrival', 'cancellation_reason'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'route_id',
        'vehicle_id',
        'driver_id',
        'reference_number',
        'departure_date',
        'scheduled_departure',
        'scheduled_arrival',
        'actual_departure',
        'actual_arrival',
        'status',
        'cancellation_reason',
        'cancelled_at',
        'trip_template_id',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'status' => TripStatus::class,
            'departure_date' => 'date',
            'scheduled_departure' => 'datetime',
            'scheduled_arrival' => 'datetime',
            'actual_departure' => 'datetime',
            'actual_arrival' => 'datetime',
            'cancelled_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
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

    /**
     * @return BelongsTo<TripTemplate, $this>
     */
    public function tripTemplate(): BelongsTo
    {
        return $this->belongsTo(TripTemplate::class);
    }

    /**
     * Bookings sold on this trip — the passenger manifest.
     *
     * @return HasMany<Booking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * @return HasMany<TripStop, $this>
     */
    public function tripStops(): HasMany
    {
        return $this->hasMany(TripStop::class)->orderBy('sequence_order');
    }
}
