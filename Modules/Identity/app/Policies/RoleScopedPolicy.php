<?php

declare(strict_types=1);

namespace Modules\Identity\Policies;

use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Database\Eloquent\Model;
use Modules\Identity\Enums\RoleName;

/**
 * Default-deny base policy for tenant-scoped resources.
 *
 * Every company-panel model gets a policy extending this class so that
 * Filament stops falling back to "allow" for models without a policy — a
 * role with no declared access sees nothing. Subclasses declare two role
 * sets: who may read and who may write.
 *
 * Row-level narrowing (own branch, own trips) is a separate concern and is
 * applied on top by the resource query scopes and by policy overrides.
 */
abstract class RoleScopedPolicy
{
    use HandlesAuthorization;

    /**
     * Roles allowed to list and view records.
     *
     * @return list<RoleName>
     */
    abstract protected function readers(): array;

    /**
     * Roles allowed to create, update and delete records.
     *
     * @return list<RoleName>
     */
    abstract protected function managers(): array;

    public function viewAny(User $user): bool
    {
        return $this->allows($user, $this->readers());
    }

    public function view(User $user, Model $record): bool
    {
        return $this->allows($user, $this->readers());
    }

    public function create(User $user): bool
    {
        return $this->allows($user, $this->managers());
    }

    public function update(User $user, Model $record): bool
    {
        return $this->allows($user, $this->managers());
    }

    public function delete(User $user, Model $record): bool
    {
        return $this->allows($user, $this->managers());
    }

    public function deleteAny(User $user): bool
    {
        return $this->allows($user, $this->managers());
    }

    public function restore(User $user, Model $record): bool
    {
        return $this->allows($user, $this->managers());
    }

    public function forceDelete(User $user, Model $record): bool
    {
        return $this->allows($user, $this->managers());
    }

    public function reorder(User $user): bool
    {
        return $this->allows($user, $this->managers());
    }

    /**
     * Platform admins operate the /admin panel and hold no tenant role, so
     * they bypass the tenant matrix. Everyone else must hold one of $roles.
     *
     * @param  list<RoleName>  $roles
     */
    protected function allows(User $user, array $roles): bool
    {
        if ($user->is_platform_admin) {
            return true;
        }

        return $user->hasAnyPanelRole($roles);
    }
}
