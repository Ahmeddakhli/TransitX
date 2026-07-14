<?php

declare(strict_types=1);

namespace Modules\Analytics\Models;

use App\Models\BaseModel;
use Modules\Organization\Models\Concerns\BelongsToTenant;

/**
 * Per-tenant, per-date, per-route aggregated operational metrics.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $date
 * @property string|null $route_id
 * @property string|null $branch_id
 * @property int $total_trips
 * @property int $on_time_trips
 * @property int $cancelled_trips
 * @property int $delayed_trips
 * @property int $total_bookings
 * @property int $total_passengers_boarded
 * @property int $total_revenue
 * @property int $total_seats_available
 * @property int $total_seats_sold
 * @property float $occupancy_rate
 * @property float $on_time_departure_rate
 * @property float $cancellation_rate
 */
class DailyAggregate extends BaseModel
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'date',
        'route_id',
        'branch_id',
        'total_trips',
        'on_time_trips',
        'cancelled_trips',
        'delayed_trips',
        'total_bookings',
        'total_passengers_boarded',
        'total_revenue',
        'total_seats_available',
        'total_seats_sold',
        'occupancy_rate',
        'on_time_departure_rate',
        'cancellation_rate',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
            'total_trips' => 'integer',
            'on_time_trips' => 'integer',
            'cancelled_trips' => 'integer',
            'delayed_trips' => 'integer',
            'total_bookings' => 'integer',
            'total_passengers_boarded' => 'integer',
            'total_revenue' => 'integer',
            'total_seats_available' => 'integer',
            'total_seats_sold' => 'integer',
            'occupancy_rate' => 'float',
            'on_time_departure_rate' => 'float',
            'cancellation_rate' => 'float',
        ];
    }
}
