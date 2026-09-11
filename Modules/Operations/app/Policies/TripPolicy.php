<?php

declare(strict_types=1);

namespace Modules\Operations\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Modules\Identity\Enums\RoleName;
use Modules\Identity\Policies\RoleScopedPolicy;
use Modules\Operations\Models\Trip;

/**
 * Drivers may read trips, but only the ones assigned to them — the row-level
 * check lives here so it holds for direct URL access, not just the list query
 * scope in TripResource.
 */
final class TripPolicy extends RoleScopedPolicy
{
    protected function readers(): array
    {
        return [
            RoleName::CompanyAdmin,
            RoleName::BranchManager,
            RoleName::Dispatcher,
            RoleName::Accountant,
            RoleName::Driver,
        ];
    }

    protected function managers(): array
    {
        return [RoleName::CompanyAdmin, RoleName::BranchManager, RoleName::Dispatcher];
    }

    public function view(User $user, Model $record): bool
    {
        if (! parent::view($user, $record)) {
            return false;
        }

        if ($user->isDriverOnly()) {
            return $record instanceof Trip && $record->driver_id === $user->driverId();
        }

        return true;
    }
}
