<?php

declare(strict_types=1);

namespace Modules\Fleet\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Modules\Fleet\Models\Driver;
use Modules\Fleet\Models\Vehicle;
use Modules\Organization\Models\Tenant;

/**
 * Scheduled command that flags vehicle documents and driver licenses
 * expiring within 30 days (FR-011, Acceptance 5).
 *
 * @see specs/001-transitx-platform-specification/spec.md FR-011
 */
final class CheckExpiringDocumentsCommand extends Command
{
    protected $signature = 'fleet:check-expiring-documents';

    protected $description = 'Flag vehicle documents and driver licences expiring within 30 days';

    /**
     * Number of days ahead to check for expiring documents.
     */
    private const EXPIRY_WARNING_DAYS = 30;

    public function handle(): int
    {
        $deadline = Carbon::now()->addDays(self::EXPIRY_WARNING_DAYS);
        $tenants = Tenant::query()->get();

        $totalAlerts = 0;

        foreach ($tenants as $tenant) {
            app()->instance('currentTenant', $tenant);

            $vehicleAlerts = $this->checkVehicles($tenant, $deadline);
            $driverAlerts = $this->checkDrivers($tenant, $deadline);

            $totalAlerts += $vehicleAlerts + $driverAlerts;
        }

        app()->forgetInstance('currentTenant');

        if ($totalAlerts === 0) {
            $this->info('No expiring documents found within the next ' . self::EXPIRY_WARNING_DAYS . ' days.');

            return self::SUCCESS;
        }

        $this->info("Found {$totalAlerts} document(s) expiring within " . self::EXPIRY_WARNING_DAYS . ' days.');

        return self::SUCCESS;
    }

    /**
     * Check vehicles for expiring insurance, inspection, and registration documents.
     */
    private function checkVehicles(Tenant $tenant, Carbon $deadline): int
    {
        $vehicles = Vehicle::query()
            ->where(function ($query) use ($deadline): void {
                $query->whereNotNull('insurance_expiry')
                    ->where('insurance_expiry', '<=', $deadline)
                    ->orWhereNotNull('inspection_expiry')
                    ->where('inspection_expiry', '<=', $deadline)
                    ->orWhereNotNull('registration_expiry')
                    ->where('registration_expiry', '<=', $deadline);
            })
            ->get();

        foreach ($vehicles as $vehicle) {
            $expiringDocs = [];

            if ($vehicle->insurance_expiry !== null && $vehicle->insurance_expiry->lte($deadline)) {
                $expiringDocs[] = 'insurance (' . $vehicle->insurance_expiry->toDateString() . ')';
            }

            if ($vehicle->inspection_expiry !== null && $vehicle->inspection_expiry->lte($deadline)) {
                $expiringDocs[] = 'inspection (' . $vehicle->inspection_expiry->toDateString() . ')';
            }

            if ($vehicle->registration_expiry !== null && $vehicle->registration_expiry->lte($deadline)) {
                $expiringDocs[] = 'registration (' . $vehicle->registration_expiry->toDateString() . ')';
            }

            if ($expiringDocs !== []) {
                $message = sprintf(
                    'Vehicle %s (%s) — expiring: %s',
                    $vehicle->plate_number,
                    $vehicle->id,
                    implode(', ', $expiringDocs),
                );

                $this->warn($message);
                Log::warning('fleet.document_expiry', [
                    'tenant_id' => $tenant->getKey(),
                    'vehicle_id' => $vehicle->getKey(),
                    'expiring_documents' => $expiringDocs,
                ]);
            }
        }

        return $vehicles->count();
    }

    /**
     * Check drivers for expiring licenses.
     */
    private function checkDrivers(Tenant $tenant, Carbon $deadline): int
    {
        $drivers = Driver::query()
            ->whereNotNull('license_expiry')
            ->where('license_expiry', '<=', $deadline)
            ->get();

        foreach ($drivers as $driver) {
            $message = sprintf(
                'Driver %s (%s) — licence expires %s',
                $driver->name,
                $driver->id,
                $driver->license_expiry->toDateString(),
            );

            $this->warn($message);
            Log::warning('fleet.licence_expiry', [
                'tenant_id' => $tenant->getKey(),
                'driver_id' => $driver->getKey(),
                'license_expiry' => $driver->license_expiry->toDateString(),
            ]);
        }

        return $drivers->count();
    }
}
