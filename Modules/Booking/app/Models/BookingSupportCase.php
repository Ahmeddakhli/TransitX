<?php

declare(strict_types=1);

namespace Modules\Booking\Models;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Organization\Models\Concerns\BelongsToTenant;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $booking_id
 * @property string $opened_by_user_id
 * @property string|null $assigned_to_user_id
 * @property string $category
 * @property string $subject
 * @property string $status
 * @property string $priority
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Booking|null $booking
 * @property-read User|null $openedBy
 * @property-read User|null $assignedTo
 * @property-read \Illuminate\Database\Eloquent\Collection<int, BookingSupportCaseMessage> $messages
 * @property-read \Illuminate\Database\Eloquent\Collection<int, BookingSupportCaseStatusLog> $statusLogs
 * @property-read \Illuminate\Database\Eloquent\Collection<int, BookingSupportCaseAssignmentLog> $assignmentLogs
 */
class BookingSupportCase extends BaseModel
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'booking_id',
        'opened_by_user_id',
        'assigned_to_user_id',
        'category',
        'subject',
        'status',
        'priority',
    ];

    /**
     * @return BelongsTo<Booking, $this>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_user_id');
    }

    /**
     * @return HasMany<BookingSupportCaseMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(BookingSupportCaseMessage::class, 'support_case_id')->orderBy('created_at');
    }

    /**
     * @return HasMany<BookingSupportCaseStatusLog, $this>
     */
    public function statusLogs(): HasMany
    {
        return $this->hasMany(BookingSupportCaseStatusLog::class, 'support_case_id')->orderBy('created_at');
    }

    /**
     * @return HasMany<BookingSupportCaseAssignmentLog, $this>
     */
    public function assignmentLogs(): HasMany
    {
        return $this->hasMany(BookingSupportCaseAssignmentLog::class, 'support_case_id')->orderBy('created_at');
    }
}
