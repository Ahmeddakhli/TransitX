<?php

declare(strict_types=1);

namespace Modules\Geography\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $name
 * @property string|null $name_ar
 * @property string $iso2
 * @property string $iso3
 * @property string|null $phone_code
 * @property bool $is_active
 * @property int $sort_order
 */
class Country extends BaseModel
{
    protected $fillable = [
        'name',
        'name_ar',
        'iso2',
        'iso3',
        'phone_code',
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
     * @return HasMany<Governorate, $this>
     */
    public function governorates(): HasMany
    {
        return $this->hasMany(Governorate::class);
    }
}
