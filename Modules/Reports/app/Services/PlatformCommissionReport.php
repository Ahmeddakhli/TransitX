<?php

declare(strict_types=1);

namespace Modules\Reports\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Booking\Enums\BookingStatus;

/**
 * What each operator owes the platform for a period.
 *
 * A booking counts once it is paid or has travelled (confirmed, boarded,
 * completed). Pending pay-later seats are not yet owed; cancelled and refunded
 * seats never are. The fee is the snapshot stored on the booking when it was
 * made, so changing a rate today does not rewrite last month.
 *
 * Bookings are attributed to the period by when they were made (created_at).
 */
class PlatformCommissionReport
{
    /**
     * @return list<array{tenant_id: string, tenant_name: string, fee_type: string, fee_value: int, passengers: int, gross: int, platform_fee: int}>
     */
    public function rows(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $counted = [
            BookingStatus::Confirmed->value,
            BookingStatus::Boarded->value,
            BookingStatus::Completed->value,
        ];

        return array_values(DB::table('tenants')
            ->leftJoin('bookings', function ($join) use ($counted, $from, $to): void {
                $join->on('bookings.tenant_id', '=', 'tenants.id')
                    ->whereIn('bookings.status', $counted)
                    ->whereNull('bookings.deleted_at')
                    ->where('bookings.created_at', '>=', $from)
                    ->where('bookings.created_at', '<', $to);
            })
            ->groupBy('tenants.id', 'tenants.name', 'tenants.platform_fee_type', 'tenants.platform_fee_value')
            ->orderBy('tenants.name')
            ->get([
                'tenants.id as tenant_id',
                'tenants.name as tenant_name',
                'tenants.platform_fee_type as fee_type',
                'tenants.platform_fee_value as fee_value',
                DB::raw('COUNT(bookings.id) as passengers'),
                DB::raw('COALESCE(SUM(bookings.total_amount), 0) as gross'),
                DB::raw('COALESCE(SUM(bookings.platform_fee), 0) as platform_fee'),
            ])
            ->map(fn (object $row): array => [
                'tenant_id' => (string) $row->tenant_id,
                'tenant_name' => (string) $row->tenant_name,
                'fee_type' => (string) $row->fee_type,
                'fee_value' => (int) $row->fee_value,
                'passengers' => (int) $row->passengers,
                'gross' => (int) $row->gross,
                'platform_fee' => (int) $row->platform_fee,
            ])
            ->all());
    }
}
