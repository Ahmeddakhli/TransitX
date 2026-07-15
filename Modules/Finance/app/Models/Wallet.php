<?php

declare(strict_types=1);

namespace Modules\Finance\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Organization\Models\Concerns\BelongsToTenant;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A polymorphic wallet owned by a Passenger, SalesAgent, or Branch.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $owner_type
 * @property string $owner_id
 * @property int $balance
 * @property int $reserved_balance
 * @property string $currency
 */
class Wallet extends BaseModel
{
    use BelongsToTenant;
    use LogsActivity;

    public $timestamps = false;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('wallet')
            ->logOnly(['balance', 'reserved_balance'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    protected $fillable = [
        'tenant_id',
        'owner_type',
        'owner_id',
        'balance',
        'reserved_balance',
        'currency',
    ];

    protected function casts(): array
    {
        return [
            'balance' => 'integer',
            'reserved_balance' => 'integer',
        ];
    }

    /**
     * @return MorphTo<\Illuminate\Database\Eloquent\Model, $this>
     */
    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return HasMany<WalletTransaction, $this>
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class);
    }
}
