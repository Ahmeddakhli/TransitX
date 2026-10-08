<?php

declare(strict_types=1);

namespace Modules\Identity\Enums;

enum RoleName: string
{
    case SuperAdmin = 'Super Admin';
    case CompanyAdmin = 'Company Admin';
    case BranchManager = 'Branch Manager';
    case Dispatcher = 'Dispatcher';
    case Accountant = 'Accountant';
    case Driver = 'Driver';

    /**
     * Roles created per tenant at provisioning time.
     * Super Admin is platform-global (null team id).
     *
     * @return list<self>
     */
    public static function tenantRoles(): array
    {
        return [
            self::CompanyAdmin,
            self::BranchManager,
            self::Dispatcher,
            self::Accountant,
            self::Driver,
        ];
    }

    /**
     * Who may take money at the counter: sell a ticket, or record cash paid
     * against a pay-later booking.
     *
     * @return list<self>
     */
    public static function counterStaff(): array
    {
        return [
            self::CompanyAdmin,
            self::BranchManager,
            self::Dispatcher,
        ];
    }

    /** Does this user hold any counter-staff role in the bound tenant? */
    public static function isCounterStaff(\App\Models\User $user): bool
    {
        foreach (self::counterStaff() as $role) {
            if ($user->hasRole($role->value)) {
                return true;
            }
        }

        return false;
    }
}
