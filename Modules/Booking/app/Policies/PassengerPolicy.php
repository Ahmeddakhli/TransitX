<?php

declare(strict_types=1);

namespace Modules\Booking\Policies;

use Modules\Identity\Enums\RoleName;
use Modules\Identity\Policies\RoleScopedPolicy;

/**
 * Passenger records carry personal data — name, phone, date of birth and an
 * encrypted national id — so they are readable by the staff who serve
 * customers and not by drivers.
 *
 * managers() is empty: passengers are created by registration, the booking
 * funnel and the counter-sale walk-in path, and edited by the passenger from
 * their own profile. Nothing in the panel should rewrite them behind the
 * customer's back.
 *
 * Filament grants full access to any model with no policy, so this class is
 * what keeps the Passenger resource from being world-readable inside a tenant.
 */
final class PassengerPolicy extends RoleScopedPolicy
{
    protected function readers(): array
    {
        return [
            RoleName::CompanyAdmin,
            RoleName::BranchManager,
            RoleName::Dispatcher,
            RoleName::Accountant,
        ];
    }

    protected function managers(): array
    {
        return [];
    }
}
