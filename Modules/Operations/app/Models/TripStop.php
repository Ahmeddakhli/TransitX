<?php

declare(strict_types=1);

namespace Modules\Operations\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Geography\Models\Station;

/**
 * @property string $id
 * @property string $trip_id
 * @property string $station_id
 * @property int $sequence_order
 * @property \Carbon\Carbon $scheduled_arrival
 * @property \Carbon\Carbon $scheduled_departure
 * @property \Carbon\Carbon|null $actual_arrival
 * @property \Carbon\Carbon|null $actual_departure
 * @property bool $pickup_allowed
 * @property bool $dropoff_allowed
 */
class TripStop extends BaseModel
{
    protected $fillable = [
        'trip_id',
        'station_id',
        'sequence_order',
        'scheduled_arrival',
        'scheduled_departure',
        'actual_arrival',
        'actual_departure',
        'pickup_allowed',
        'dropoff_allowed',
    ];

    protected function casts(): array
    {
        return [
            'sequence_order' => 'integer',
            'scheduled_arrival' => 'datetime',
            'scheduled_departure' => 'datetime',
            'actual_arrival' => 'datetime',
            'actual_departure' => 'datetime',
            'pickup_allowed' => 'boolean',
            'dropoff_allowed' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Trip, $this>
     */
    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    /**
     * @return BelongsTo<Station, $this>
     */
    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class);
    }
}
