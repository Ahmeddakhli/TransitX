<?php

declare(strict_types=1);

namespace Modules\Booking\Models;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use Modules\Organization\Models\Concerns\BelongsToTenant;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $support_case_id
 * @property string|null $actor_user_id
 * @property-read User|null $actor
 * @property string|null $previous_status
 * @property string $new_status
 * @property string $reason
 * @property \Illuminate\Support\Carbon $created_at
 */
class BookingSupportCaseStatusLog extends BaseModel
{
    use BelongsToTenant;

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Booking support case status history is append-only.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Booking support case status history is append-only.');
        });
    }

    protected $fillable = [
        'tenant_id',
        'support_case_id',
        'actor_user_id',
        'previous_status',
        'new_status',
        'reason',
        'created_at',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    /**
     * @return BelongsTo<BookingSupportCase, $this>
     */
    public function supportCase(): BelongsTo
    {
        return $this->belongsTo(BookingSupportCase::class, 'support_case_id');
    }
}
