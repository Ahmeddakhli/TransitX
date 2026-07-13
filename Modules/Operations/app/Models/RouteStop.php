<?php

declare(strict_types=1);

namespace Modules\Operations\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Geography\Models\Station;

/**
 * A single stop along a route with cumulative fare from the origin.
 *
 * @property string $id
 * @property string $route_id
 * @property string $station_id
 * @property int $sequence_order
 * @property int $time_offset_minutes
 * @property int $fare_from_origin
 * @property int|null $child_fare_from_origin
 * @property int|null $special_fare_from_origin
 * @property bool $pickup_allowed
 * @property bool $dropoff_allowed
 */
class RouteStop extends BaseModel
{
    protected $fillable = [
        'route_id',
        'station_id',
        'sequence_order',
        'time_offset_minutes',
        'fare_from_origin',
        'child_fare_from_origin',
        'special_fare_from_origin',
        'pickup_allowed',
        'dropoff_allowed',
    ];

    protected function casts(): array
    {
        return [
            'sequence_order' => 'integer',
            'time_offset_minutes' => 'integer',
            'fare_from_origin' => 'integer',
            'child_fare_from_origin' => 'integer',
            'special_fare_from_origin' => 'integer',
            'pickup_allowed' => 'boolean',
            'dropoff_allowed' => 'boolean',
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
     * @return BelongsTo<Station, $this>
     */
    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class);
    }
}
