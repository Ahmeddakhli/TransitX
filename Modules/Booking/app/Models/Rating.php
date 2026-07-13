<?php

declare(strict_types=1);

namespace Modules\Booking\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Organization\Models\Concerns\BelongsToTenant;

/**
 * A passenger's rating for a completed trip (FR-061).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $booking_id
 * @property string $passenger_id
 * @property string $trip_id
 * @property string|null $driver_id
 * @property int    $stars       1–5
 * @property string|null $comment
 * @property bool   $is_approved Moderation flag
 */
class Rating extends BaseModel
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'booking_id',
        'passenger_id',
        'trip_id',
        'driver_id',
        'stars',
        'comment',
        'is_approved',
    ];

    protected function casts(): array
    {
        return [
            'stars' => 'integer',
            'is_approved' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Booking, $this>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
