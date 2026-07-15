<?php

declare(strict_types=1);

namespace Modules\Sales\Models;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Organization\Models\Concerns\BelongsToTenant;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $sales_agent_id
 * @property int $total_amount Piastres.
 * @property string $approved_by
 * @property \Illuminate\Support\Carbon|null $paid_at
 * @property string|null $notes
 */
class AgentSettlement extends BaseModel
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'sales_agent_id',
        'total_amount',
        'approved_by',
        'paid_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'total_amount' => 'integer',
            'paid_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<SalesAgent, $this>
     */
    public function salesAgent(): BelongsTo
    {
        return $this->belongsTo(SalesAgent::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return HasMany<CommissionEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(CommissionEntry::class, 'settlement_id');
    }
}
