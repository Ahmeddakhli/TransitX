<?php

declare(strict_types=1);

namespace Modules\Booking\Models;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Organization\Models\Concerns\BelongsToTenant;

/**
 * A registered passenger (travels on trips via bookings).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $user_id
 * @property string|null $national_id
 * @property \Carbon\Carbon|null $date_of_birth
 * @property string|null $gender
 */
class Passenger extends BaseModel
{
    use BelongsToTenant;
    use SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'user_id',
        'national_id',
        'date_of_birth',
        'gender',
    ];

    protected function casts(): array
    {
        return [
            'national_id' => 'encrypted',
            'date_of_birth' => 'date',
            'gender' => 'string',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Every ticket this passenger holds, newest first.
     *
     * @return HasMany<Booking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class)->latest('created_at');
    }
}
