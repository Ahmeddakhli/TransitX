<?php

declare(strict_types=1);

namespace Modules\Finance\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Gate;
use Modules\Finance\Models\Payment;
use Modules\Finance\Models\TaxDefinition;
use Modules\Finance\Observers\PaymentObserver;
use Modules\Finance\Policies\TaxDefinitionPolicy;
use Modules\Finance\Services\PaymentGateway\FakePaymentGateway;
use Modules\Finance\Services\PaymentGateway\FawryGateway;
use Modules\Finance\Services\PaymentGateway\PaymentGatewayManager;
use Modules\Finance\Services\PaymentGateway\PaymobGateway;
use Modules\Finance\Services\PaymentGateway\StripeGateway;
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

            // Register the fake driver for development/testing only. It settles
            // payments instantly without contacting anyone, so registering it in
            // production would let any caller mint wallet balance.
            if (! $this->app->environment('production')) {
                $manager->register(new FakePaymentGateway());
            }

            // Register the Paymob driver.
            $manager->register(new PaymobGateway());

            // Register the Fawry driver.
            $manager->register(new FawryGateway());

            // Register the Stripe driver.
            $manager->register(new StripeGateway());

            return $manager;
        });
    }

    public function boot(): void
    {
        parent::boot();

        // Payment state is written from four different places — two webhook
        // handlers, RefundPaymentAction and each gateway's topUp(). An observer
        // cannot be bypassed by a code path that did not know about it.
        Payment::observe(PaymentObserver::class);

        Gate::policy(TaxDefinition::class, TaxDefinitionPolicy::class);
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
