<?php

declare(strict_types=1);

namespace Modules\Booking\Models;

use App\Models\BaseModel;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Fleet\Models\Seat;
use Modules\Operations\Models\Trip;

/**
 * A time-limited reservation of a seat on a trip segment.
 *
 * @property string $id
 * @property string $trip_id
 * @property string $seat_id
 * @property int    $from_stop_sequence
 * @property int    $to_stop_sequence
 * @property string $held_by
 * @property Carbon $expires_at
 * @property Carbon $created_at
 */
class SeatHold extends BaseModel
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'trip_id',
        'seat_id',
        'from_stop_sequence',
        'to_stop_sequence',
        'held_by',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'from_stop_sequence' => 'integer',
            'to_stop_sequence' => 'integer',
            'expires_at' => 'datetime',
            'created_at' => 'datetime',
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
     * @return BelongsTo<Seat, $this>
     */
    public function seat(): BelongsTo
    {
        return $this->belongsTo(Seat::class);
    }

    /**
     * Check if this hold has expired.
     */
    public function isExpired(): bool
    {
        return Carbon::now()->greaterThanOrEqualTo($this->expires_at);
    }
}
