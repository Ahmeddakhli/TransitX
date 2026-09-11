<?php

declare(strict_types=1);

namespace Modules\Geography\Policies;

use Modules\Identity\Enums\RoleName;
use Modules\Identity\Policies\RoleScopedPolicy;

final class StationPolicy extends RoleScopedPolicy
{
    protected function readers(): array
    {
        return [RoleName::CompanyAdmin, RoleName::BranchManager, RoleName::Dispatcher];
    }

    protected function managers(): array
    {
        return [RoleName::CompanyAdmin, RoleName::Dispatcher];
    }
}
