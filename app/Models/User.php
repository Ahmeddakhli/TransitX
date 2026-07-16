<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Laravel\Sanctum\HasApiTokens;
use Modules\Identity\Enums\RoleName;
use Modules\Notifications\Contracts\HasFcmTokens;
use Modules\Organization\Models\Employee;
use Modules\Organization\Models\Tenant;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser, HasFcmTokens, HasTenants, MustVerifyEmail
{
    use HasApiTokens;

    /** @use HasFactory<UserFactory> */
    use HasFactory;
    use HasRoles;
    use HasUuids;
    use Notifiable;
    use SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
        'locale',
        'fcm_tokens',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_platform_admin' => 'boolean',
            'fcm_tokens' => 'array',
        ];
    }

    /**
     * FCM device tokens this user's booking/trip pushes are delivered to.
     *
     * @return list<string>
     */
    public function routeNotificationForFcm(mixed $notification = null): array
    {
        /** @var list<string> */
        return $this->fcm_tokens ?? [];
    }

    /**
     * @return HasOne<Employee, $this>
     */
    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    /**
     * The tenant this user acts within. A user is either a Passenger or an
     * Employee; both carry the tenant link. Queried without the tenant global
     * scope because this runs before the tenant context is bound.
     * Passenger resolution is added in US1.
     */
    public function tenantId(): ?string
    {
        return $this->employee()->withoutGlobalScopes()->value('tenant_id');
    }

    /**
     * The branch this user belongs to (via Employee). Returns null for
     * platform admins or users without an employee record.
     */
    public function branchId(): ?string
    {
        return $this->employee()->withoutGlobalScopes()->value('branch_id');
    }

    /**
     * Check if the user is a branch manager for the current tenant.
     */
    public function isBranchManager(): bool
    {
        return $this->hasRole(RoleName::BranchManager->value);
    }

    /**
     * Actor type for API payloads: 'passenger' or 'employee'.
     * Passenger resolution is added in US1.
     */
    public function actorType(): ?string
    {
        if ($this->employee()->withoutGlobalScopes()->exists()) {
            return 'employee';
        }

        return null;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return match ($panel->getId()) {
            'admin' => (bool) $this->is_platform_admin,
            'company' => $this->tenantId() !== null,
            default => false,
        };
    }

    /**
     * @return Collection<int, Tenant>
     */
    public function getTenants(Panel $panel): Collection
    {
        return Tenant::query()
            ->whereIn('id', $this->employee()->withoutGlobalScopes()->select('tenant_id'))
            ->get()
            ->values();
    }

    public function canAccessTenant(Model $tenant): bool
    {
        return $this->tenantId() === $tenant->getKey();
    }
}
