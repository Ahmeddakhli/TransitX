<?php

declare(strict_types=1);

namespace Modules\Finance\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Finance\Services\PaymentGateway\FakePaymentGateway;
use Modules\Finance\Services\PaymentGateway\PaymentGatewayManager;
use Modules\Finance\Services\PaymentGateway\PaymobGateway;
use Nwidart\Modules\Support\ModuleServiceProvider;

class FinanceServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Finance';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'finance';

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

    /**
     * Register module services.
     */
    public function register(): void
    {
        parent::register();

        $this->app->singleton(PaymentGatewayManager::class, function (): PaymentGatewayManager {
            $manager = new PaymentGatewayManager();

            // Register the fake driver for development/testing.
            $manager->register(new FakePaymentGateway());

            // Register the Paymob driver.
            $manager->register(new PaymobGateway());

            return $manager;
        });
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
