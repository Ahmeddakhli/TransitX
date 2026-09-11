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
 * @property string $gender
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

    public const GENDER_UNISEX = 'unisex';
    public const GENDER_MALE = 'male';
    public const GENDER_FEMALE = 'female';

    /** @var list<string> */
    public const GENDERS = [
        self::GENDER_UNISEX,
        self::GENDER_MALE,
        self::GENDER_FEMALE,
    ];

    protected $fillable = [
        'vehicle_id',
        'label',
        'row_number',
        'position',
        'gender',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'row_number' => 'integer',
            'gender' => 'string',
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
