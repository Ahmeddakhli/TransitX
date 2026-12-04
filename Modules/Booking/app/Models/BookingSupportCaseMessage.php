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
 * @property string|null $author_user_id
 * @property-read User|null $author
 * @property string $audience
 * @property string $body
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class BookingSupportCaseMessage extends BaseModel
{
    use BelongsToTenant;

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Booking support case messages are append-only.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Booking support case messages are append-only.');
        });
    }

    protected $fillable = [
        'tenant_id',
        'support_case_id',
        'author_user_id',
        'audience',
        'body',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_user_id');
    }

    /**
     * @return BelongsTo<BookingSupportCase, $this>
     */
    public function supportCase(): BelongsTo
    {
        return $this->belongsTo(BookingSupportCase::class, 'support_case_id');
    }
}
