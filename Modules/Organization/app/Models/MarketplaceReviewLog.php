<?php

declare(strict_types=1);

namespace Modules\Organization\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use LogicException;
use Modules\Organization\Models\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property string $tenant_id
 * @property string|null $previous_status
 * @property string $new_status
 * @property string|null $reason
 * @property string|null $reviewed_by
 * @property \Illuminate\Support\Carbon $created_at
 */
class MarketplaceReviewLog extends Model
{
    use BelongsToTenant;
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

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Marketplace review history is append-only.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Marketplace review history is append-only.');
        });
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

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
