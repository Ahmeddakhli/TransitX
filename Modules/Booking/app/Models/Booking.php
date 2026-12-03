<?php

declare(strict_types=1);

namespace Modules\Booking\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Booking\Enums\BookingStatus;
use Modules\Fleet\Models\Seat;
use Modules\Operations\Models\Trip;
use Modules\Operations\Models\TripStop;
use Modules\Organization\Models\Concerns\BelongsToTenant;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A seat booking on a trip segment.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $trip_id
 * @property string $passenger_id
 * @property string $seat_id
 * @property string $pickup_stop_id
 * @property string $dropoff_stop_id
 * @property int $from_stop_sequence
 * @property int $to_stop_sequence
 * @property string $reference_number
 * @property string $qr_code
 * @property string|null $receipt_token_hash
 * @property \Illuminate\Support\Carbon|null $receipt_token_expires_at
 * @property string|null $qr_credential_hash
 * @property \Illuminate\Support\Carbon|null $qr_issued_at
 * @property \Illuminate\Support\Carbon|null $qr_revoked_at
 * @property BookingStatus $status
 * @property string $fare_type
 * @property int $fare_amount
 * @property int $discount_amount
 * @property int $tax_amount
 * @property int $total_amount
 * @property int $paid_amount
 * @property int $refunded_amount
 * @property string $currency
 * @property string $payment_method
 * @property string|null $coupon_id
 * @property string|null $group_reference
 * @property string|null $booked_by
 * @property string|null $sales_agent_id
 * @property \Illuminate\Support\Carbon|null $pay_later_expires_at
 * @property string|null $boarded_at
 * @property string|null $completed_at
 * @property \Illuminate\Support\Carbon|null $cancelled_at
 * @property string|null $cancellation_reason
 * @property string $confirmation_mode
 * @property string|null $operator_confirmation_status
 * @property \Illuminate\Support\Carbon|null $operator_confirmation_due_at
 * @property \Illuminate\Support\Carbon|null $operator_responded_at
 * @property string|null $operator_responded_by
 * @property string|null $operator_response_reason
 * @property string $payment_collection_status
 * @property string $cancellation_policy_version
 * @property int $cancellation_cutoff_hours_snapshot
 */
class Booking extends BaseModel
{
    use BelongsToTenant;
    use LogsActivity;
    use SoftDeletes;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('booking')
            ->logOnly(['status', 'paid_amount', 'refunded_amount', 'payment_method', 'total_amount', 'operator_confirmation_status', 'operator_responded_at', 'payment_collection_status', 'cancellation_policy_version', 'cancellation_cutoff_hours_snapshot'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    protected $fillable = [
        'tenant_id',
        'trip_id',
        'passenger_id',
        'seat_id',
        'pickup_stop_id',
        'dropoff_stop_id',
        'from_stop_sequence',
        'to_stop_sequence',
        'reference_number',
        'qr_code',
        'status',
        'fare_type',
        'fare_amount',
        'discount_amount',
        'tax_amount',
        'total_amount',
        'paid_amount',
        'refunded_amount',
        'platform_fee',
        'currency',
        'payment_method',
        'coupon_id',
        'group_reference',
        'booked_by',
        'sales_agent_id',
        'pay_later_expires_at',
        'boarded_at',
        'completed_at',
        'cancelled_at',
        'cancellation_reason',
        'confirmation_mode',
        'operator_confirmation_status',
        'operator_confirmation_due_at',
        'operator_responded_at',
        'operator_responded_by',
        'operator_response_reason',
        'payment_collection_status',
        'cancellation_policy_version',
        'cancellation_cutoff_hours_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'from_stop_sequence' => 'integer',
            'to_stop_sequence' => 'integer',
            'fare_amount' => 'integer',
            'discount_amount' => 'integer',
            'tax_amount' => 'integer',
            'total_amount' => 'integer',
            'paid_amount' => 'integer',
            'refunded_amount' => 'integer',
            'cancellation_cutoff_hours_snapshot' => 'integer',
            'status' => BookingStatus::class,
            'pay_later_expires_at' => 'datetime',
            'receipt_token_expires_at' => 'datetime',
            'qr_issued_at' => 'datetime',
            'qr_revoked_at' => 'datetime',
            'operator_confirmation_due_at' => 'datetime',
            'operator_responded_at' => 'datetime',
            'boarded_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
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
     * @return BelongsTo<Passenger, $this>
     */
    public function passenger(): BelongsTo
    {
        return $this->belongsTo(Passenger::class);
    }

    /**
     * @return BelongsTo<Seat, $this>
     */
    public function seat(): BelongsTo
    {
        return $this->belongsTo(Seat::class);
    }

    /**
     * @return BelongsTo<TripStop, $this>
     */
    public function pickupStop(): BelongsTo
    {
        return $this->belongsTo(TripStop::class, 'pickup_stop_id');
    }

    /**
     * @return BelongsTo<TripStop, $this>
     */
    public function dropoffStop(): BelongsTo
    {
        return $this->belongsTo(TripStop::class, 'dropoff_stop_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasOne<Rating, $this>
     */
    public function rating(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Rating::class);
    }


    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<BookingSupportCase, $this>
     */
    public function supportCases(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(BookingSupportCase::class);
    }

    /**
     * Transition status with guard check.
     *
     * @throws \InvalidArgumentException
     */
    public function transitionStatus(BookingStatus $newStatus, ?string $reason = null): void
    {
        $oldStatus = $this->status;

        if (!$oldStatus->canTransitionTo($newStatus)) {
            throw new \InvalidArgumentException(
                "Cannot transition booking status from {$oldStatus->value} to {$newStatus->value}",
            );
        }

        $this->status = $newStatus;

        if ($reason !== null) {
            $this->cancellation_reason = $reason;
        }

        $this->save();
    }
}
