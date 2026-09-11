<?php

declare(strict_types=1);

namespace Modules\Website\Models;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Fleet\Models\VehicleType;
use Modules\Geography\Models\Station;
use Modules\Organization\Models\Concerns\BelongsToTenant;

/**
 * A request to charter/rent a whole bus (private hire) submitted from the
 * public website. Handled by staff via the admin panel.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property string $phone
 * @property string|null $vehicle_type_id
 * @property int $passenger_count
 * @property string|null $origin_station_id
 * @property string|null $destination_station_id
 * @property \Carbon\Carbon $travel_date
 * @property string|null $notes
 * @property string $status
 * @property string|null $handled_by
 */
class CharterRequest extends BaseModel
{
    use BelongsToTenant;
    use SoftDeletes;

    public const STATUS_PENDING = 'pending';
    public const STATUS_CONTACTED = 'contacted';
    public const STATUS_QUOTED = 'quoted';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'tenant_id',
        'name',
        'phone',
        'vehicle_type_id',
        'passenger_count',
        'origin_station_id',
        'destination_station_id',
        'travel_date',
        'notes',
        'status',
        'handled_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'travel_date' => 'date',
            'passenger_count' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<VehicleType, $this>
     */
    public function vehicleType(): BelongsTo
    {
        return $this->belongsTo(VehicleType::class);
    }

    /**
     * @return BelongsTo<Station, $this>
     */
    public function originStation(): BelongsTo
    {
        return $this->belongsTo(Station::class, 'origin_station_id');
    }

    /**
     * @return BelongsTo<Station, $this>
     */
    public function destinationStation(): BelongsTo
    {
        return $this->belongsTo(Station::class, 'destination_station_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
