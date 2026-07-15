<?php

declare(strict_types=1);

namespace Modules\Sales\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Booking\Models\Booking;
use Modules\Organization\Models\Concerns\BelongsToTenant;
use RuntimeException;

/**
 * Immutable commission ledger entry (FR-047). Amount is always positive;
 * `type` carries the sign. The only permitted update is stamping
 * `settlement_id` during settlement approval (FR-048).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $sales_agent_id
 * @property string $booking_id
 * @property string $type
 * @property int $amount Piastres.
 * @property int $rate_percent Basis points snapshot at sale time.
 * @property string|null $settlement_id
 */
class CommissionEntry extends BaseModel
{
    use BelongsToTenant;

    public const string TYPE_EARNED = 'earned';

    public const string TYPE_CLAWBACK = 'clawback';

    public const null UPDATED_AT = null;

    protected $fillable = [
        'tenant_id',
        'sales_agent_id',
        'booking_id',
        'type',
        'amount',
        'rate_percent',
        'settlement_id',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'rate_percent' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $entry): void {
            $dirty = array_keys($entry->getDirty());

            if ($dirty !== ['settlement_id']) {
                throw new RuntimeException(
                    'Commission entries are immutable; only settlement_id may be stamped (FR-047).',
                );
            }
        });

        static::deleting(function (): void {
            throw new RuntimeException('Commission entries are immutable and may never be deleted (FR-047).');
        });
    }

    /**
     * @return BelongsTo<SalesAgent, $this>
     */
    public function salesAgent(): BelongsTo
    {
        return $this->belongsTo(SalesAgent::class);
    }

    /**
     * @return BelongsTo<Booking, $this>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /**
     * @return BelongsTo<AgentSettlement, $this>
     */
    public function settlement(): BelongsTo
    {
        return $this->belongsTo(AgentSettlement::class, 'settlement_id');
    }
}
