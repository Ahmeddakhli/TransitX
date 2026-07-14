<?php

declare(strict_types=1);

namespace Modules\Notifications\Models;

use App\Models\BaseModel;
use Modules\Organization\Models\Concerns\BelongsToTenant;

/**
 * Per-tenant notification channel configuration.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $channel      mail, fcm, sms
 * @property bool   $enabled
 * @property array<string, mixed>|null $config   Provider-specific settings
 */
class ChannelConfig extends BaseModel
{
    use BelongsToTenant;

    protected $table = 'notification_channel_configs';

    protected $fillable = [
        'tenant_id',
        'channel',
        'enabled',
        'config',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'config' => 'array',
        ];
    }
}
