<?php

declare(strict_types=1);

namespace Modules\Geography\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Gate;
use Modules\Geography\Console\BenchmarkSpatialCommand;
use Modules\Geography\Models\Station;
use Modules\Geography\Policies\StationPolicy;
use Nwidart\Modules\Support\ModuleServiceProvider;

class GeographyServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Geography';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'geography';

    /**
     * Command classes to register.
     *
     * @var string[]
     */
    // protected array $commands = [];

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
        $this->commands([
            BenchmarkSpatialCommand::class,
        ]);

        parent::boot();

        Gate::policy(Station::class, StationPolicy::class);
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
