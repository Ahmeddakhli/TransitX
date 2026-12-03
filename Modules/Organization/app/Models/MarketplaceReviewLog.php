<?php

declare(strict_types=1);

namespace Modules\Organization\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class MarketplaceReviewLog extends Model
{
    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Marketplace review logs are append-only.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Marketplace review logs are append-only.');
        });
    }

    protected $table = 'marketplace_review_logs';

    public $timestamps = false;

    protected $fillable = [
        'tenant_id',
        'previous_status',
        'new_status',
        'reason',
        'reviewed_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
        ];
    }
}
