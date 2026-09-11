<?php

declare(strict_types=1);

namespace Modules\Organization\Policies;

use Modules\Identity\Enums\RoleName;
use Modules\Identity\Policies\RoleScopedPolicy;

/**
 * The company record is tenant configuration — company admins only.
 */
final class CompanyPolicy extends RoleScopedPolicy
{
    protected function readers(): array
    {
        return [RoleName::CompanyAdmin];
    }

    protected function managers(): array
    {
        return [RoleName::CompanyAdmin];
    }
}
