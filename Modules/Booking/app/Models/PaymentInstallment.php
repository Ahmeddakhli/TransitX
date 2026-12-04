<?php

declare(strict_types=1);

namespace Modules\Booking\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A partial payment applied to a booking's outstanding balance (FR-052).
 *
 * @property string $id
 * @property string $booking_id
 * @property int    $amount   Piastres
 * @property string $method
 * @property string|null $received_by
 * @property string|null $idempotency_key
 * @property string $created_at
 */
class PaymentInstallment extends BaseModel
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'booking_id',
        'amount',
        'method',
        'received_by',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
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
