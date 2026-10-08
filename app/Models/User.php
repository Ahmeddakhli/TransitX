<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Laravel\Sanctum\HasApiTokens;
use Modules\Booking\Models\Passenger;
use Modules\Fleet\Models\Driver;
use Modules\Identity\Enums\RoleName;
use Modules\Notifications\Contracts\HasFcmTokens;
use Modules\Notifications\Contracts\HasSmsPhone;
use Modules\Organization\Models\Employee;
use Modules\Organization\Models\Tenant;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser, HasFcmTokens, HasLocalePreference, HasSmsPhone, HasTenants, MustVerifyEmail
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
        'timezone',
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
     * Where this user's SMS notifications go.
     *
     * This was the reason every SMS in the system silently reached nobody:
     * SmsChannel's first guard is `$notifiable instanceof HasSmsPhone`, and
     * **no model in the codebase implemented it**. Trip-delay and trip-cancel
     * notifications returned at that line, every time, for every recipient —
     * and the tests stayed green because they all used Notification::fake(),
     * which intercepts before any channel runs.
     */
    public function routeNotificationForSms(mixed $notification = null): ?string
    {
        $phone = trim((string) ($this->phone ?? ''));

        return $phone === '' ? null : $phone;
    }

    /**
     * The language this user has actually chosen.
     *
     * `users.locale` has existed since the first migration and nothing ever
     * read it. Laravel resolves `__()` at send time, which for a queued
     * notification is whatever locale the worker booted with — the
     * application default, for everybody. A user who picked English received
     * Arabic. Laravel's NotificationSender honours this contract, so
     * implementing it is the whole fix.
     */
    public function preferredLocale(): ?string
    {
        $locale = (string) ($this->locale ?? '');

        // Fall through to the application default rather than trusting a
        // value that is no longer a supported locale.
        return in_array($locale, ['ar', 'en'], true) ? $locale : null;
    }

    /**
     * @return HasOne<Employee, $this>
     */
    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    /**
     * @return HasOne<Passenger, $this>
     */
    public function passenger(): HasOne
    {
        return $this->hasOne(Passenger::class);
    }

    /**
     * @return HasOne<Driver, $this>
     */
    public function driver(): HasOne
    {
        return $this->hasOne(Driver::class);
    }

    /**
     * The tenant this user acts within. Queried without the tenant global scope
     * because this runs before the tenant context is bound.
     *
     * A user reaches a tenant through whichever of the three membership records
     * they hold: Employee, Passenger or Driver. Only the Employee branch was
     * ever implemented — the docblock said passengers carried the link too and
     * left "Passenger resolution is added in US1" behind, and it was not.
     *
     * The consequence was not a missing feature. `TenantScope` binds
     * `currentTenant` from this method and `TenantOwnedScope` leaves a query
     * untouched when nothing is bound, so every passenger and every driver ran
     * every `tenant.scope` route with no tenant filter at all: they listed other
     * operators' branches, and `POST /api/v1/bookings` accepted another
     * operator's trip id and wrote the booking into THAT tenant, consuming
     * their seat inventory under this passenger's id.
     *
     * Employee first: staff membership is the stronger claim, and it is what
     * the Filament panels and the spatie/permission team id are keyed on.
     */
    /**
     * The timezone this user's calendar days are decided in.
     *
     * Their own setting if they have one, the configured default otherwise.
     * Delegates rather than duplicating the rule: {@see \App\Support\Time\LocalDay}
     * is the single place that decides, and it also validates, because a stored
     * identifier can be one this system no longer recognises.
     */
    public function effectiveTimezone(): string
    {
        return app(\App\Support\Time\LocalDay::class)->timezoneFor($this);
    }

    public function tenantId(): ?string
    {
        return $this->employee()->withoutGlobalScopes()->value('tenant_id')
            ?? $this->passenger()->withoutGlobalScopes()->value('tenant_id')
            ?? $this->driver()->withoutGlobalScopes()->value('tenant_id');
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
     * The Driver record id linked to this user, or null when the user is not
     * a driver. Read without global scopes so it also resolves before the
     * tenant context is bound.
     */
    public function driverId(): ?string
    {
        return $this->driver()->withoutGlobalScopes()->value('id');
    }

    /**
     * Role names effective for authorization in the currently bound tenant.
     *
     * A user linked to a Driver record but carrying no role assignment is
     * treated as a Driver: the domain link is the stronger signal, and it
     * keeps a driver created without an explicit role assignment from
     * silently falling through to the default-deny branch.
     *
     * @return list<string>
     */
    public function panelRoles(): array
    {
        /** @var list<string> $names */
        $names = $this->getRoleNames()->all();

        if ($names === [] && $this->driverId() !== null) {
            return [RoleName::Driver->value];
        }

        return $names;
    }

    /**
     * Whether the user holds any of the given roles in the current tenant.
     *
     * @param  list<RoleName>  $roles
     */
    public function hasAnyPanelRole(array $roles): bool
    {
        $wanted = array_map(fn (RoleName $role): string => $role->value, $roles);

        return array_intersect($wanted, $this->panelRoles()) !== [];
    }

    /**
     * A driver with no management role. Such users may only ever see their
     * own trips, the passengers on those trips, and their own performance.
     */
    public function isDriverOnly(): bool
    {
        if ($this->is_platform_admin) {
            return false;
        }

        return $this->panelRoles() === [RoleName::Driver->value];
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
