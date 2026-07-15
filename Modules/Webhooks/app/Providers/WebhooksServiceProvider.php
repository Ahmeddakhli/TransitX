<?php

declare(strict_types=1);

namespace Modules\Webhooks\Providers;

use Nwidart\Modules\Support\ModuleServiceProvider;

class WebhooksServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Webhooks';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'webhooks';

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
     * Register bindings in the container.
     */
    public function register(): void
    {
        parent::register();
    }

    /**
     * Bootstrap module services.
     */
    public function boot(): void
    {
        parent::boot();
    }
}
