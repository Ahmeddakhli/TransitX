<?php

declare(strict_types=1);

namespace Modules\Organization\Models;

use App\Models\BaseModel;
use Illuminate\Support\Carbon;
use Modules\Organization\Enums\TenantStatus;

/**
 * @property string $id
 * @property string $name
 * @property string $slug
 * @property string $plan
 * @property TenantStatus $status
 * @property Carbon|null $trial_ends_at
 */
class Tenant extends BaseModel
{
    protected $fillable = [
        'name',
        'slug',
        'plan',
        'status',
        'trial_ends_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => TenantStatus::class,
            'trial_ends_at' => 'date',
        ];
    }

    public function isOperational(): bool
    {
        if ($this->status === TenantStatus::Trial) {
            return $this->trial_ends_at === null || $this->trial_ends_at->isFuture();
        }

        return $this->status->isOperational();
    }
}
