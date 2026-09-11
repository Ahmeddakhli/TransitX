<?php

declare(strict_types=1);

namespace Modules\Operations\Policies;

use Modules\Identity\Enums\RoleName;
use Modules\Identity\Policies\RoleScopedPolicy;

final class RoutePolicy extends RoleScopedPolicy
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
        return [RoleName::CompanyAdmin, RoleName::Dispatcher];
    }
}
