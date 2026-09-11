<?php

declare(strict_types=1);

namespace Modules\Fleet\Policies;

use Modules\Identity\Enums\RoleName;
use Modules\Identity\Policies\RoleScopedPolicy;

/**
 * Driver records are staff data: drivers themselves never browse the roster.
 */
final class DriverPolicy extends RoleScopedPolicy
{
    protected function readers(): array
    {
        return [RoleName::CompanyAdmin, RoleName::BranchManager, RoleName::Dispatcher];
    }

    protected function managers(): array
    {
        return [RoleName::CompanyAdmin, RoleName::BranchManager];
    }
}
