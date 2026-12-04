<?php

declare(strict_types=1);

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Booking\Models\Passenger;

/**
 * Loyalty points transaction for a passenger.
 *
 * @property int $id
 * @property string $passenger_id
 * @property string $type
 * @property int $points
 * @property string|null $description
 * @property string|null $reference_type
 * @property string|null $reference_id
 * @property \Illuminate\Support\Carbon|null $expires_at
 * @property \Illuminate\Support\Carbon $created_at
 */
class LoyaltyPoint extends Model
{
    protected $table = 'loyalty_points';

    public $timestamps = false;

    protected $fillable = [
        'passenger_id',
        'type',
        'points',
        'description',
        'reference_type',
        'reference_id',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'points' => 'integer',
            'expires_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Passenger, $this>
     */
    public function passenger(): BelongsTo
    {
        return $this->belongsTo(Passenger::class);
    }
}
