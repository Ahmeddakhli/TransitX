<?php

declare(strict_types=1);

namespace Modules\Webhooks\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $webhook_id
 * @property string $event_type
 * @property array<string, mixed> $payload
 * @property int|null $response_code
 * @property string|null $response_body
 * @property string $status
 * @property int $attempts
 * @property string|null $attempted_at
 * @property string|null $last_error_at
 * @property string|null $last_error_message
 * @property string|null $next_retry_at
 */
class WebhookDelivery extends BaseModel
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_SUCCESS = 'success';
    public const STATUS_FAILED = 'failed';
    public const STATUS_RETRYING = 'retrying';

    protected $fillable = [
        'webhook_id',
        'event_type',
        'payload',
        'response_code',
        'response_body',
        'status',
        'attempts',
        'attempted_at',
        'last_error_at',
        'last_error_message',
        'next_retry_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'attempts' => 'integer',
            'attempted_at' => 'datetime',
            'last_error_at' => 'datetime',
            'next_retry_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Webhook, $this>
     */
    public function webhook(): BelongsTo
    {
        return $this->belongsTo(Webhook::class);
    }
}
