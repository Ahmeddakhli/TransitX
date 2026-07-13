<?php

declare(strict_types=1);

namespace Modules\Fleet\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Lookup table for vehicle categories (e.g., Minibus, Coach, VIP).
 *
 * @property string $id
 * @property string $name
 * @property string|null $name_ar
 * @property int $default_capacity
 * @property bool $is_active
 * @property int $sort_order
 */
class VehicleType extends BaseModel
{
    protected $fillable = [
        'name',
        'name_ar',
        'default_capacity',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'default_capacity' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return HasMany<Vehicle, $this>
     */
    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }
}
