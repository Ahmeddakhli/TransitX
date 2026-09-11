<?php

declare(strict_types=1);

namespace Modules\Operations\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Gate;
use Modules\Operations\Models\Route;
use Modules\Operations\Models\Trip;
use Modules\Operations\Policies\RoutePolicy;
use Modules\Operations\Policies\TripPolicy;
use Nwidart\Modules\Support\ModuleServiceProvider;

class OperationsServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Operations';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'operations';

    /**
     * Command classes to register.
     *
     * @var string[]
     */
    protected array $commands = [
        \Modules\Operations\Commands\SimulateTripTrackingCommand::class,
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

        Gate::policy(Route::class, RoutePolicy::class);
        Gate::policy(Trip::class, TripPolicy::class);
    }

    /**
     * Define module schedules.
     *
     * @param $schedule
     */
    // protected function configureSchedules(Schedule $schedule): void
    // {
    //     $schedule->command('inspire')->hourly();
    // }
}
