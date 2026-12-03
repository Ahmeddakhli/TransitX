<?php

declare(strict_types=1);

namespace Modules\Booking\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Organization\Models\Concerns\BelongsToTenant;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $support_case_id
 * @property string|null $actor_user_id
 * @property string|null $previous_status
 * @property string $new_status
 * @property string $reason
 */
class BookingSupportCaseStatusLog extends BaseModel
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $fillable = [
        'tenant_id',
        'support_case_id',
        'actor_user_id',
        'previous_status',
        'new_status',
        'reason',
    ];

    /**
     * @return BelongsTo<BookingSupportCase, $this>
     */
    public function supportCase(): BelongsTo
    {
        return $this->belongsTo(BookingSupportCase::class, 'support_case_id');
    }
}
