<?php

declare(strict_types=1);

namespace Modules\Sales\Policies;

use Modules\Identity\Enums\RoleName;
use Modules\Identity\Policies\RoleScopedPolicy;

final class SalesAgentPolicy extends RoleScopedPolicy
{
    protected function readers(): array
    {
        return [RoleName::CompanyAdmin, RoleName::Accountant];
    }

    protected function managers(): array
    {
        return [RoleName::CompanyAdmin, RoleName::Accountant];
    }
}
