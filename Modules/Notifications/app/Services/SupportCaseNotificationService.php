<?php

declare(strict_types=1);

namespace Modules\Notifications\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Modules\Booking\Models\Booking;
use Modules\Booking\Models\BookingSupportCase;
use Modules\Identity\Enums\RoleName;
use Modules\Notifications\Notifications\SupportCaseActivityNotification;
use Modules\Organization\Models\Tenant;

class SupportCaseNotificationService
{
    public function notifyOperatorStaff(
        BookingSupportCase $case,
        string $eventId,
        string $eventType,
    ): void {
        try {
            $context = $this->context($case);
            if ($context === null) {
                return;
            }

            $roleNames = array_map(
                static fn (RoleName $role): string => $role->value,
                RoleName::counterStaff(),
            );

            $userIds = DB::table('employees')
                ->join('model_has_roles', function ($join): void {
                    $join->on('model_has_roles.model_uuid', '=', 'employees.user_id')
                        ->on('model_has_roles.tenant_id', '=', 'employees.tenant_id')
                        ->where('model_has_roles.model_type', User::class);
                })
                ->join('roles', function ($join): void {
                    $join->on('roles.id', '=', 'model_has_roles.role_id')
                        ->on('roles.tenant_id', '=', 'employees.tenant_id');
                })
                ->where('employees.tenant_id', $case->tenant_id)
                ->whereNull('employees.deleted_at')
                ->whereIn('roles.name', $roleNames)
                ->where('roles.guard_name', 'web')
                ->distinct()
                ->pluck('employees.user_id');

            $recipients = User::query()->whereIn('id', $userIds)->get();
            if ($recipients->isEmpty()) {
                return;
            }

            Notification::send($recipients, new SupportCaseActivityNotification(
                bookingId: (string) $context['booking']->getKey(),
                referenceNumber: (string) $context['booking']->reference_number,
                supportCaseId: (string) $case->getKey(),
                eventId: $eventId,
                eventType: $eventType,
                recipientKind: 'operator',
                tenant: (string) $case->tenant_id,
            ));
        } catch (\Throwable $exception) {
            Log::error('Failed to notify operator staff about support case activity', [
                'support_case_id' => $case->getKey(),
                'tenant_id' => $case->tenant_id,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    public function notifyPassenger(
        BookingSupportCase $case,
        string $eventId,
        string $eventType,
    ): void {
        try {
            $context = $this->context($case);
            if ($context === null) {
                return;
            }

            $passengerUser = $context['booking']->passenger()->with('user')->first()?->user;
            if ($passengerUser === null) {
                return;
            }

            Notification::send($passengerUser, new SupportCaseActivityNotification(
                bookingId: (string) $context['booking']->getKey(),
                referenceNumber: (string) $context['booking']->reference_number,
                supportCaseId: (string) $case->getKey(),
                eventId: $eventId,
                eventType: $eventType,
                recipientKind: 'passenger',
                tenant: (string) $case->tenant_id,
            ));
        } catch (\Throwable $exception) {
            Log::error('Failed to notify passenger about support case activity', [
                'support_case_id' => $case->getKey(),
                'tenant_id' => $case->tenant_id,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * @return array{booking: Booking, tenant: Tenant}|null
     */
    private function context(BookingSupportCase $case): ?array
    {
        $booking = Booking::withoutGlobalScopes()
            ->whereKey($case->booking_id)
            ->where('tenant_id', $case->tenant_id)
            ->first();

        $tenant = Tenant::withoutGlobalScopes()
            ->whereKey($case->tenant_id)
            ->first();

        if ($booking === null || $tenant === null) {
            return null;
        }

        return [
            'booking' => $booking,
            'tenant' => $tenant,
        ];
    }
}
