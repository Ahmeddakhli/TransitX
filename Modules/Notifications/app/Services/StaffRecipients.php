<?php

declare(strict_types=1);

namespace Modules\Notifications\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Modules\Identity\Enums\RoleName;
use Modules\Organization\Models\Employee;

/**
 * Who on a company's staff should hear about a given kind of event.
 *
 * Notifying "the company" is the easy mistake and the one that kills a
 * notification system: a dispatcher who receives every refund query and a
 * bookkeeper who receives every trip delay both stop reading. The least-
 * notification principle applies here — a person is told about something only
 * when it falls inside their job.
 *
 * Roles are resolved through Spatie, scoped to the tenant, and a user who
 * holds no relevant role is simply not in the list. An event that resolves to
 * nobody notifies nobody: silence is better than telling the wrong person that
 * money is stuck.
 */
class StaffRecipients
{
    /**
     * People who answer for money: failed refunds, payment problems.
     */
    public const FINANCE = [RoleName::Accountant, RoleName::CompanyAdmin];

    /**
     * People who answer for the running of trips: cancellations, driver and
     * vehicle problems.
     */
    public const OPERATIONS = [RoleName::Dispatcher, RoleName::BranchManager, RoleName::CompanyAdmin];

    /**
     * Staff of one tenant holding any of the given roles.
     *
     * @param  list<RoleName>  $roles
     * @return Collection<int, User>
     */
    public function forTenant(string $tenantId, array $roles): Collection
    {
        $userIds = Employee::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->pluck('user_id')
            ->filter()
            ->unique();

        if ($userIds->isEmpty()) {
            return collect();
        }

        $wanted = array_map(static fn (RoleName $role): string => $role->value, $roles);

        /** @var Collection<int, User> $users */
        $users = User::query()
            ->whereIn('id', $userIds)
            ->with('roles')
            ->get()
            // Filtered in PHP rather than with a whereHas: role assignment is
            // tenant-scoped through Spatie's team support, and a SQL join here
            // would silently ignore that scoping and notify an accountant at a
            // company they merely used to work for.
            ->filter(static fn (User $user): bool => array_intersect($wanted, $user->panelRoles()) !== [])
            ->values();

        return $users;
    }

    /**
     * Platform operators, who are not staff of any single tenant.
     *
     * @return Collection<int, User>
     */
    public function platformAdmins(): Collection
    {
        /** @var Collection<int, User> $users */
        $users = User::query()->where('is_platform_admin', true)->get();

        return $users;
    }
}
