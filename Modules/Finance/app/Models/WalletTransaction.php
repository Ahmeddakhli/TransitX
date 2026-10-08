<?php

declare(strict_types=1);

namespace Modules\Finance\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Organization\Models\Concerns\BelongsToTenant;

/**
 * An immutable wallet transaction with balance snapshots.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $wallet_id
 * @property string $type
 * @property int $amount
 * @property int $balance_before
 * @property int $balance_after
 * @property string $description
 * @property string|null $reference_type
 * @property string|null $reference_id
 * @property \Illuminate\Support\Carbon $created_at
 */
class WalletTransaction extends BaseModel
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $fillable = [
        'tenant_id',
        'wallet_id',
        'type',
        'amount',
        'balance_before',
        'balance_after',
        'description',
        'reference_type',
        'reference_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'balance_before' => 'integer',
            'balance_after' => 'integer',
            // $timestamps is off (the ledger is append-only, no updated_at), so
            // created_at is not cast automatically. Without this the wallet
            // page called ->translatedFormat() on a string and returned 500.
            'created_at' => 'datetime',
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
