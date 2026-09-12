<?php

declare(strict_types=1);

namespace Modules\Organization\Models;

use App\Models\BaseModel;
use Modules\Organization\Models\Concerns\BelongsToTenant;

/**
 * A single per-tenant configuration value.
 *
 * @property string $key
 * @property mixed  $value
 */
class TenantSetting extends BaseModel
{
    use BelongsToTenant;

    protected $table = 'tenant_settings';

    protected $fillable = [
        'tenant_id',
        'key',
        'value',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'array',
        ];
    }
}
