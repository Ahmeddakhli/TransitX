<?php

declare(strict_types=1);

namespace Modules\Geography\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Scout\Searchable;

/**
 * @property string $id
 * @property string $city_id
 * @property string $name
 * @property string|null $name_ar
 * @property string $code
 * @property string $type
 * @property string|null $latitude
 * @property string|null $longitude
 * @property string|null $address
 * @property bool $is_active
 * @property int $sort_order
 */
class Station extends BaseModel
{
    use Searchable;
    public const TYPE_TERMINAL = 'terminal';
    public const TYPE_HUB = 'hub';
    public const TYPE_ROADSIDE_STOP = 'roadside_stop';

    protected $fillable = [
        'city_id',
        'name',
        'name_ar',
        'code',
        'type',
        'latitude',
        'longitude',
        'address',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<City, $this>
     */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function toSearchableArray(): array
    {
        $array = $this->toArray();

        $array['city_name'] = $this->city?->name;
        $array['city_name_ar'] = $this->city?->name_ar;

        return $array;
    }
}
