<?php

declare(strict_types=1);

namespace Modules\Finance\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Finance\Enums\PaymentStatus;
use Modules\Organization\Models\Concerns\BelongsToTenant;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A payment record linked to a wallet transaction via a payment gateway.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $wallet_id
 * @property int $amount
 * @property string $gateway
 * @property string|null $gateway_reference
 * @property array<string, mixed>|null $gateway_response
 * @property PaymentStatus $status
 */
class Payment extends BaseModel
{
    use BelongsToTenant;
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('payment')
            ->logOnly(['status', 'amount', 'gateway', 'gateway_reference'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    protected $fillable = [
        'tenant_id',
        'wallet_id',
        'amount',
        'gateway',
        'gateway_reference',
        'gateway_response',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'gateway_response' => 'array',
            'status' => PaymentStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Wallet, $this>
     */
    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }
}
