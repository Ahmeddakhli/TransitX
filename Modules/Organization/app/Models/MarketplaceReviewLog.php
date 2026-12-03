<?php

declare(strict_types=1);

namespace Modules\Organization\Models;

use Illuminate\Database\Eloquent\Model;

class MarketplaceReviewLog extends Model
{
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
