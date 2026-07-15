<?php

declare(strict_types=1);

namespace Modules\Operations\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Laravel\Scout\Searchable;
use Modules\Geography\Models\Station;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Concerns\BelongsToTenant;
use Modules\Organization\Models\Concerns\HasBranchScope;

/**
 * An ordered, fare-defined path between two stations with intermediate stops.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $branch_id
 * @property string $name
 * @property string|null $name_ar
 * @property string $origin_station_id
 * @property string $destination_station_id
 * @property int|null $distance_km
 * @property int|null $estimated_duration_minutes
 * @property int $round_trip_discount_percent
 * @property bool $is_active
 */
class Route extends BaseModel
{
    use BelongsToTenant;
    use HasBranchScope;
    use Searchable;
    use SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'name',
        'name_ar',
        'origin_station_id',
        'destination_station_id',
        'distance_km',
        'estimated_duration_minutes',
        'round_trip_discount_percent',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'distance_km' => 'integer',
            'estimated_duration_minutes' => 'integer',
            'round_trip_discount_percent' => 'integer',
            'is_active' => 'boolean',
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
     * @return BelongsTo<Station, $this>
     */
    public function originStation(): BelongsTo
    {
        return $this->belongsTo(Station::class, 'origin_station_id');
    }

    /**
     * @return BelongsTo<Station, $this>
     */
    public function destinationStation(): BelongsTo
    {
        return $this->belongsTo(Station::class, 'destination_station_id');
    }

    /**
     * @return HasMany<RouteStop, $this>
     */
    public function routeStops(): HasMany
    {
        return $this->hasMany(RouteStop::class)->orderBy('sequence_order');
    }

    /**
     * @return array<string, mixed>
     */
    public function toSearchableArray(): array
    {
        $array = $this->toArray();

        $array['origin_station_name'] = $this->originStation?->name;
        $array['origin_station_name_ar'] = $this->originStation?->name_ar;
        $array['destination_station_name'] = $this->destinationStation?->name;
        $array['destination_station_name_ar'] = $this->destinationStation?->name_ar;

        return $array;
    }
}
