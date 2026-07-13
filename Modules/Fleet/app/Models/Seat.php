<?php

declare(strict_types=1);

namespace Modules\Fleet\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A physical seat within a vehicle, materialized from the seat-layout grid.
 *
 * @property string $id
 * @property string $vehicle_id
 * @property string $label
 * @property int $row_number
 * @property string $position
 * @property bool $is_active
 */
class Seat extends BaseModel
{
    public const POSITION_WINDOW = 'window';
    public const POSITION_AISLE = 'aisle';
    public const POSITION_MIDDLE = 'middle';

    /** @var list<string> */
    public const POSITIONS = [
        self::POSITION_WINDOW,
        self::POSITION_AISLE,
        self::POSITION_MIDDLE,
    ];

    protected $fillable = [
        'vehicle_id',
        'label',
        'row_number',
        'position',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'row_number' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Vehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }
}
