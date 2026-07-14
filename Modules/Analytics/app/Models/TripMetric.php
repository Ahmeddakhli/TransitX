<?php

declare(strict_types=1);

namespace Modules\Analytics\Models;

use App\Models\BaseModel;
use Modules\Organization\Models\Concerns\BelongsToTenant;

/**
 * Per-trip computed metrics, updated incrementally on events.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $trip_id
 * @property string $route_id
 * @property string $branch_id
 * @property string $departure_date
 * @property string $status
 * @property int $total_seats
 * @property int $booked_seats
 * @property int $boarded_count
 * @property int $revenue
 * @property bool $is_on_time
 * @property bool $is_cancelled
 * @property bool $is_delayed
 */
class TripMetric extends BaseModel
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'trip_id',
        'route_id',
        'branch_id',
        'departure_date',
        'status',
        'total_seats',
        'booked_seats',
        'boarded_count',
        'revenue',
        'is_on_time',
        'is_cancelled',
        'is_delayed',
    ];

    protected function casts(): array
    {
        return [
            'departure_date' => 'date:Y-m-d',
            'total_seats' => 'integer',
            'booked_seats' => 'integer',
            'boarded_count' => 'integer',
            'revenue' => 'integer',
            'is_on_time' => 'boolean',
            'is_cancelled' => 'boolean',
            'is_delayed' => 'boolean',
        ];
    }
}
