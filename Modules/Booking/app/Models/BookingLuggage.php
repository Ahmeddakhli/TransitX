<?php

declare(strict_types=1);

namespace Modules\Booking\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Snapshot of luggage pieces and price for a booking.
 *
 * @property string $id
 * @property string $booking_id
 * @property int    $pieces
 * @property int    $total_price   Piastres
 */
class BookingLuggage extends BaseModel
{
    public const UPDATED_AT = null;

    protected $table = 'booking_luggage';

    protected $fillable = [
        'booking_id',
        'pieces',
        'total_price',
    ];

    protected function casts(): array
    {
        return [
            'pieces' => 'integer',
            'total_price' => 'integer',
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
