<?php

declare(strict_types=1);

namespace Modules\AI\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Nwidart\Modules\Support\ModuleServiceProvider;

class AIServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'AI';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'ai';

    /**
     * Register module services.
     */
    public function register(): void
    {
        $this->app->register(EventServiceProvider::class);
        $this->app->register(RouteServiceProvider::class);

        // Bind the JsonSchema contract to the concrete implementation
        // so that tool schema() methods can receive an injectable instance.
        $this->app->bind(
            \Illuminate\Contracts\JsonSchema\JsonSchema::class,
            \Illuminate\JsonSchema\JsonSchemaTypeFactory::class,
        );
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
