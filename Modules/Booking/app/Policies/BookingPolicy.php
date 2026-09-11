<?php

declare(strict_types=1);

namespace Modules\Booking\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Modules\Booking\Models\Booking;
use Modules\Identity\Enums\RoleName;
use Modules\Identity\Policies\RoleScopedPolicy;

/**
 * Bookings are read-only inside the company panel — they are created through
 * the booking funnel and the counter-sale action, never edited by hand.
 *
 * Drivers see the passengers of their own trips only.
 */
final class BookingPolicy extends RoleScopedPolicy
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
        return [];
    }

    public function view(User $user, Model $record): bool
    {
        if (! parent::view($user, $record)) {
            return false;
        }

        if ($user->isDriverOnly()) {
            return $record instanceof Booking
                && $record->trip !== null
                && $record->trip->driver_id === $user->driverId();
        }

        return true;
    }
}
