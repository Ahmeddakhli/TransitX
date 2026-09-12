<?php

declare(strict_types=1);

namespace Modules\Notifications\Providers;

use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Notification;
use Modules\Notifications\Channels\DedupedDatabaseChannel;
use Modules\Notifications\Channels\FcmChannel;
use Modules\Notifications\Channels\SmsChannel;
use Modules\Notifications\Console\PruneNotifications;
use Modules\Notifications\Console\SendTripReminders;
use Modules\Notifications\Services\Sms\SmsProvider;
use Modules\Notifications\Services\Sms\TwilioProvider;
use Modules\Notifications\Services\Sms\VonageProvider;
use Nwidart\Modules\Support\ModuleServiceProvider;

class NotificationsServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Notifications';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'notifications';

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

        // Bind the default SMS provider (Vonage; fallback to Twilio via env)
        $this->app->singleton(SmsProvider::class, function ($app) {
            $driver = config('services.sms.default', 'vonage');

            return $driver === 'twilio'
                ? new TwilioProvider()
                : new VonageProvider();
        });
    }

    /**
     * Bootstrap module services.
     */
    public function boot(): void
    {
        parent::boot();

        // Register console commands
        $this->commands([
            SendTripReminders::class,
            PruneNotifications::class,
        ]);

        // Register custom notification channels
        Notification::resolved(function (ChannelManager $manager): void {
            $manager->extend('fcm', function ($app) {
                return $app->make(FcmChannel::class);
            });

            $manager->extend('sms', function ($app) {
                return $app->make(SmsChannel::class);
            });

            // Replace Laravel's database channel with the deduplicating one.
            // Laravel's inserts a row on every run, so a queue retry tells the
            // passenger twice that their trip was cancelled.
            $manager->extend('database', function ($app) {
                return $app->make(DedupedDatabaseChannel::class);
            });
        });
    }
}
