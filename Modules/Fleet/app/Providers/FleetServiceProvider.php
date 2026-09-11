<?php

declare(strict_types=1);

namespace Modules\Fleet\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Gate;
use Modules\Fleet\Console\CheckExpiringDocumentsCommand;
use Modules\Fleet\Models\Driver;
use Modules\Fleet\Models\SeatLayout;
use Modules\Fleet\Models\Vehicle;
use Modules\Fleet\Models\VehicleType;
use Modules\Fleet\Policies\DriverPolicy;
use Modules\Fleet\Policies\SeatLayoutPolicy;
use Modules\Fleet\Policies\VehiclePolicy;
use Modules\Fleet\Policies\VehicleTypePolicy;
use Nwidart\Modules\Support\ModuleServiceProvider;

class FleetServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Fleet';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'fleet';

    /**
     * Command classes to register.
     *
     * @var string[]
     */
    protected array $commands = [
        CheckExpiringDocumentsCommand::class,
    ];

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();

        Gate::policy(Driver::class, DriverPolicy::class);
        Gate::policy(SeatLayout::class, SeatLayoutPolicy::class);
        Gate::policy(Vehicle::class, VehiclePolicy::class);
        Gate::policy(VehicleType::class, VehicleTypePolicy::class);
    }

    /**
     * Define module schedules.
     */
    protected function configureSchedules(Schedule $schedule): void
    {
        $schedule->command('fleet:check-expiring-documents')->daily();
    }
}
