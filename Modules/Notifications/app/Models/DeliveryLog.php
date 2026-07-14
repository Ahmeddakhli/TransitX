<?php

declare(strict_types=1);

namespace Modules\Notifications\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Organization\Models\Concerns\BelongsToTenant;

/**
 * Delivery-log record tracking notification status per channel per recipient.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $notifiable_type
 * @property string $notifiable_id
 * @property string $type            Notification class or type identifier
 * @property string $channel         fcm, sms, mail
 * @property string $status          pending, sent, failed, delivered
 * @property string|null $subject    Notification title/subject
 * @property string|null $body       Notification body content
 * @property string|null $sent_at
 * @property string|null $delivered_at
 * @property string|null $failed_at
 * @property string|null $error_message
 * @property array<string, mixed>|null $metadata  Provider message IDs, extra context
 */
class DeliveryLog extends BaseModel
{
    use BelongsToTenant;

    protected $table = 'notification_deliveries';

    protected $fillable = [
        'tenant_id',
        'notifiable_type',
        'notifiable_id',
        'type',
        'channel',
        'status',
        'subject',
        'body',
        'sent_at',
        'delivered_at',
        'failed_at',
        'error_message',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'failed_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    /**
     * Get the parent notifiable model (passenger, employee, etc.).
     *
     * @return MorphTo<\Illuminate\Database\Eloquent\Model, $this>
     */
    public function notifiable(): MorphTo
    {
        return $this->morphTo();
    }
}
