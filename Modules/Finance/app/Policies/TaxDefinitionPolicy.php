<?php

declare(strict_types=1);

namespace Modules\Finance\Policies;

use Modules\Identity\Enums\RoleName;
use Modules\Identity\Policies\RoleScopedPolicy;

final class TaxDefinitionPolicy extends RoleScopedPolicy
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
