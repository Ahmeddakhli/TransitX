<?php

declare(strict_types=1);

namespace Modules\Booking\Models;

use App\Models\BaseModel;
use LogicException;
use Modules\Organization\Models\Concerns\BelongsToTenant;

/**
 * Immutable audit entry for support case ownership changes.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $support_case_id
 * @property string|null $previous_assignee_user_id
 * @property string|null $assigned_to_user_id
 * @property string|null $assigned_by_user_id
 * @property string|null $reason
 * @property \Illuminate\Support\Carbon $created_at
 */
class BookingSupportCaseAssignmentLog extends BaseModel
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $fillable = [
        'tenant_id',
        'support_case_id',
        'previous_assignee_user_id',
        'assigned_to_user_id',
        'assigned_by_user_id',
        'reason',
        'created_at',
    ];

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Booking support case assignment history is append-only.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Booking support case assignment history is append-only.');
        });
    }

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
        ];
    }
}
